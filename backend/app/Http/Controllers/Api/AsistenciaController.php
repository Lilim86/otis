<?php

namespace App\Http\Controllers\Api;

use App\Models\Asistencia;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** Control de asistencia: un registro por persona y día. El atraso se calcula solo con la hora de entrada. */
class AsistenciaController extends CrudController
{
    protected string $modelo = Asistencia::class;

    protected array $con = ['personal'];

    protected array $buscar = ['observacion'];

    protected array $filtros = ['personal_id', 'tipo'];

    protected array $fechas = ['fecha'];

    protected array $orden = [['fecha', 'desc'], ['id', 'desc']];

    protected array $padres = ['personal' => 'personal'];

    protected function reglas(?Model $registro): array
    {
        $personal = request()->input('personal_id', $registro?->personal_id);

        return [
            'personal_id' => ['required', $this->existe('personal')],
            'fecha' => ['required', 'date', 'before_or_equal:today',
                Rule::unique('asistencias', 'fecha')->where('personal_id', $personal)->whereNull('deleted_at')->ignore($registro?->getKey())],
            'tipo' => ['required', Rule::in(array_keys(config('sofia.tipos_asistencia')))],
            'hora_entrada' => ['nullable', 'date_format:H:i,H:i:s', Rule::requiredIf(request()->input('tipo') === 'PRESENTE')],
            'hora_salida' => ['nullable', 'date_format:H:i,H:i:s', 'after:hora_entrada'],
            'horas_extra' => ['nullable', 'numeric', 'min:0', 'max:12'],
            'observacion' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** Minutos de atraso: si llegó después de la hora de entrada más la tolerancia, cuenta desde la hora de entrada. */
    protected function datosParaGuardar(array $datos): array
    {
        foreach (['hora_entrada', 'hora_salida'] as $h) {
            $datos[$h] = ! empty($datos[$h]) ? substr($datos[$h], 0, 5) : null;
        }
        $datos['horas_extra'] = $datos['tipo'] === 'PRESENTE' ? (float) ($datos['horas_extra'] ?? 0) : 0;
        $datos['minutos_atraso'] = 0;

        if ($datos['tipo'] === 'PRESENTE' && ! empty($datos['hora_entrada'])) {
            $oficial = Carbon::createFromFormat('H:i', config('sofia.rrhh.hora_entrada'));
            $llegada = Carbon::createFromFormat('H:i', $datos['hora_entrada']);
            $minutos = (int) $oficial->diffInMinutes($llegada, false);
            $datos['minutos_atraso'] = $minutos > config('sofia.rrhh.tolerancia_minutos') ? $minutos : 0;
        } else {
            $datos['hora_entrada'] = $datos['hora_salida'] = null;
        }

        return $datos;
    }
}
