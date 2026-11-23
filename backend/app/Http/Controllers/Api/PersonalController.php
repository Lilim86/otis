<?php

namespace App\Http\Controllers\Api;

use App\Models\Personal;
use App\Services\RrhhService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** Legajo del personal: alta con su contrato y sueldo, ficha (antigüedad, vacaciones) y retiro con finiquito. */
class PersonalController extends CrudController
{
    protected string $modelo = Personal::class;

    protected array $con = ['cargo', 'profesion', 'zonaBase'];

    protected array $buscar = ['nombres', 'apellidos', 'ci'];

    protected array $filtros = ['cargo_id', 'profesion_id', 'tipo_contrato', 'zona_base_id', 'disponible'];

    protected array $fechas = ['fecha_ingreso'];

    protected array $orden = [['apellidos', 'asc']];

    protected array $padres = ['cargo' => 'cargo', 'profesion' => 'profesión'];

    public function __construct(private RrhhService $rrhh) {}

    /** ?tecnicos=1: solo los técnicos según la regla única (para los selectores de técnico). */
    protected function filtrosExtra(\Illuminate\Database\Eloquent\Builder $consulta, Request $request): void
    {
        if ($request->boolean('tecnicos')) {
            $consulta->tecnicos();
        }
    }

    protected function reglas(?Model $registro): array
    {
        return [
            'cargo_id' => ['required', $this->existe('cargos')],
            'profesion_id' => ['required', $this->existe('profesiones')],
            'ci' => ['required', 'string', 'max:50', $this->unico('personal', 'ci', $registro)],
            'nombres' => ['required', 'string', 'max:255'],
            'apellidos' => ['required', 'string', 'max:255'],
            'fecha_nacimiento' => ['nullable', 'date', 'before:-14 years'],
            'sexo' => ['nullable', Rule::in(array_keys(config('sofia.sexos')))],
            'estado_civil' => ['nullable', Rule::in(array_keys(config('sofia.estados_civiles')))],
            'direccion' => ['nullable', 'string', 'max:255'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'correo' => ['nullable', 'email', 'max:120'],
            'fecha_ingreso' => ['nullable', 'date', 'before_or_equal:+1 month'],
            'tipo_contrato' => ['nullable', Rule::in(array_keys(config('sofia.tipos_contrato_laboral')))],
            'fin_contrato' => ['nullable', 'date', 'after:fecha_ingreso', Rule::requiredIf(in_array(request()->input('tipo_contrato'), ['PLAZO_FIJO', 'EVENTUAL'], true))],
            // No se puede pagar menos del salario mínimo nacional a jornada completa.
            'haber_basico_bs' => ['nullable', 'numeric', 'min:'.config('sofia.rrhh.salario_minimo'), 'max:999999'],
            'nua_cua' => ['nullable', 'string', 'max:20'],
            'nro_asegurado_cns' => ['nullable', 'string', 'max:20'],
            'banco_pago' => ['nullable', 'string', 'max:80'],
            'cuenta_pago' => ['nullable', 'string', 'max:40'],
            // Despacho de emergencias: desde dónde sale y si hoy puede atender.
            'zona_base_id' => ['nullable', $this->existe('zonas')],
            'disponible' => ['sometimes', 'boolean'],
        ];
    }

    protected function datosParaGuardar(array $datos): array
    {
        $datos['tipo_contrato'] ??= 'INDEFINIDO';
        $datos['haber_basico_bs'] ??= 0;

        return $datos;
    }

    /** Ficha del trabajador: antigüedad, bono, vacaciones, ausencias y cómo quedaría su finiquito hoy. */
    public function legajo(Request $request, string $id): JsonResponse
    {
        $p = $this->modelo::with(['cargo', 'profesion'])->findOrFail($id);
        $al = $p->fecha_retiro ?? today();
        $f = $request->validate(['motivo' => ['nullable', Rule::in(array_keys(config('sofia.motivos_retiro')))], 'fecha' => ['nullable', 'date']]);

        return response()->json(['data' => [
            'personal' => $p,
            'antiguedad' => $this->rrhh->antiguedad($p, $al),
            'bono_antiguedad' => $this->rrhh->bonoAntiguedad($p, $al),
            'porcentaje_antiguedad' => $this->rrhh->porcentajeAntiguedad($this->rrhh->antiguedad($p, $al)['anios']),
            'vacaciones' => $this->rrhh->vacaciones($p, $al),
            'ausencias' => $p->ausencias()->orderByDesc('fecha_inicio')->limit(30)->get(),
            'asistencia_mes' => $p->asistencias()->whereBetween('fecha', [today()->startOfMonth()->toDateString(), today()->toDateString()])
                ->selectRaw('tipo, count(*) as dias, coalesce(sum(minutos_atraso), 0) as atraso, coalesce(sum(horas_extra), 0) as extra')->groupBy('tipo')->get(),
            // Simulación: lo que se le pagaría si se fuera en esa fecha y por ese motivo.
            'finiquito' => $p->fecha_ingreso
                ? $this->rrhh->finiquito($p, Carbon::parse($f['fecha'] ?? $al), $p->motivo_retiro ?? $f['motivo'] ?? 'RENUNCIA')
                : null,
        ]]);
    }

    /** Baja del trabajador: fecha y motivo de retiro; queda registrado el finiquito. */
    public function retiro(Request $request, string $id): JsonResponse
    {
        $p = $this->modelo::findOrFail($id);
        $f = $request->validate([
            'fecha_retiro' => ['required', 'date', 'before_or_equal:+1 month'],
            'motivo_retiro' => ['required', Rule::in(array_keys(config('sofia.motivos_retiro')))],
        ]);

        $finiquito = $this->rrhh->retirar($p, Carbon::parse($f['fecha_retiro']), $f['motivo_retiro']);

        return response()->json(['message' => 'Baja registrada. Finiquito: Bs '.number_format($finiquito['total'], 2, ',', '.').'.', 'data' => $finiquito]);
    }

    /** Finiquito en PDF para firmar (el real si ya se retiró; si no, la simulación con ?fecha=&motivo=). */
    public function finiquito(Request $request, string $id)
    {
        $p = $this->modelo::with(['cargo'])->findOrFail($id);
        $f = $request->validate(['motivo' => ['nullable', Rule::in(array_keys(config('sofia.motivos_retiro')))], 'fecha' => ['nullable', 'date']]);
        $fecha = $p->fecha_retiro ?? Carbon::parse($f['fecha'] ?? today());
        $motivo = $p->motivo_retiro ?? $f['motivo'] ?? 'RENUNCIA';

        return Pdf::loadView('rrhh.finiquito', ['d' => [
            'emisor' => config('sofia.emisor'), 'p' => $p, 'fecha' => $fecha, 'motivo' => config("sofia.motivos_retiro.{$motivo}"),
            'simulacion' => ! $p->fecha_retiro, 'f' => $this->rrhh->finiquito($p, $fecha, $motivo),
        ]])->setPaper('letter')->stream("Finiquito_{$p->ci}.pdf");
    }
}
