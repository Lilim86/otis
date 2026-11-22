<?php

namespace App\Http\Controllers\Api;

use App\Models\Asistencia;
use App\Models\Ausencia;
use App\Models\Personal;
use App\Services\RrhhService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Vacaciones, permisos y licencias. Se registran (REG), el jefe las aprueba (APR) o las rechaza (ANL).
 * Al aprobarlas quedan marcados esos días en la asistencia; una vacación no puede pasar del saldo que tiene la persona.
 */
class AusenciaController extends CrudController
{
    protected string $modelo = Ausencia::class;

    protected bool $conAprobacion = true;

    protected array $estadosSinEdicion = ['APR', 'ANL'];

    protected array $con = ['personal'];

    protected array $buscar = ['motivo'];

    protected array $filtros = ['personal_id', 'tipo'];

    protected array $fechas = ['fecha_inicio'];

    protected array $orden = [['fecha_inicio', 'desc'], ['id', 'desc']];

    protected array $padres = ['personal' => 'personal'];

    public function __construct(private RrhhService $rrhh) {}

    protected function reglas(?Model $registro): array
    {
        return [
            'personal_id' => ['required', $this->existe('personal')],
            'tipo' => ['required', Rule::in(array_keys(config('sofia.tipos_ausencia')))],
            'fecha_inicio' => ['required', 'date'],
            'fecha_fin' => ['required', 'date', 'after_or_equal:fecha_inicio'],
            'con_goce' => ['nullable', 'boolean'],
            'motivo' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** Los días hábiles los cuenta el sistema; la vacación y las licencias de ley siempre son con goce de haber. */
    protected function datosParaGuardar(array $datos): array
    {
        $datos['dias_habiles'] = $this->rrhh->diasHabiles(Carbon::parse($datos['fecha_inicio']), Carbon::parse($datos['fecha_fin']));
        if ($datos['tipo'] === 'CUMPLEANOS') {
            $datos['dias_habiles'] = min(0.5, $datos['dias_habiles']);
        }
        $datos['con_goce'] = in_array($datos['tipo'], ['PERMISO', 'OTRO'], true) ? (bool) ($datos['con_goce'] ?? true) : true;

        if ($datos['dias_habiles'] <= 0) {
            throw ValidationException::withMessages(['fecha_fin' => 'Entre esas fechas no hay días hábiles.']);
        }

        return $datos;
    }

    public function aprobar(string $id)
    {
        $ausencia = $this->buscarRegistro($id);

        if ($ausencia->tipo === 'VACACION') {
            $saldo = $this->rrhh->vacaciones(Personal::findOrFail($ausencia->personal_id), $ausencia->fecha_inicio, $ausencia->id)['saldo'];
            if ($ausencia->dias_habiles > $saldo) {
                throw ValidationException::withMessages(['dias_habiles' => "No alcanza el saldo de vacaciones: tiene {$saldo} día(s) y pide {$ausencia->dias_habiles}."]);
            }
        }

        DB::transaction(function () use ($ausencia) {
            $ausencia->aprobar();

            // Los días hábiles quedan marcados en la asistencia (sin pisar lo que ya se registró).
            $tipo = match ($ausencia->tipo) { 'VACACION' => 'VACACION', 'PERMISO', 'CUMPLEANOS', 'OTRO' => 'PERMISO', default => 'LICENCIA' };
            $feriados = config('sofia.mantenimiento.feriados', []);
            for ($d = $ausencia->fecha_inicio->copy(); $d->lte($ausencia->fecha_fin); $d->addDay()) {
                if (! $d->isWeekend() && ! in_array($d->format('m-d'), $feriados, true)) {
                    Asistencia::firstOrCreate(['personal_id' => $ausencia->personal_id, 'fecha' => $d->toDateString()], ['tipo' => $tipo, 'observacion' => config("sofia.tipos_ausencia.{$ausencia->tipo}")]);
                }
            }
        });

        return $this->recurso($ausencia);
    }
}
