<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\RegistroResource;
use App\Models\Emergencia;
use App\Models\Equipo;
use App\Services\DespachoService;
use App\Services\EmergenciaService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Emergencias con despacho inteligente: al registrarlas se clasifican (criticidad, componente y repuesto
 * probables), la bandeja las ordena por prioridad y se propone el técnico a mandar.
 */
class EmergenciaController extends CrudController
{
    protected string $modelo = Emergencia::class;

    protected ?string $soloDelTecnico = 'tecnico_id';

    protected ?array $agruparPor = ['situacion', 'sofia.situaciones_emergencia'];

    protected array $con = ['equipo.edificio.zona', 'tecnico.zonaBase', 'insumoSugerido', 'visita'];

    protected array $buscar = ['descripcion_fallo'];

    protected array $filtros = ['equipo_id', 'gravedad', 'situacion', 'criticidad', 'tecnico_id', 'prioridad'];

    protected array $fechas = ['created_at'];

    protected array $padres = ['equipo' => 'equipo'];

    public function __construct(private DespachoService $despacho, private EmergenciaService $emergencias) {}

    protected function reglas(?Model $registro): array
    {
        return [
            // Los ascensores pasaron a equipos (módulo único).
            'equipo_id' => ['required', $this->existe('equipos'), function ($a, $v, $fallar) use ($registro) {
                // Solo equipos activos (una emergencia vieja puede conservar el suyo).
                if ((int) $v !== (int) $registro?->equipo_id) {
                    $equipo = Equipo::with('edificio')->find($v);
                    if (! $equipo?->estado || $equipo->estado_registro === 'ANL') {
                        $fallar('El equipo está dado de baja o anulado: elige un equipo activo.');
                    } elseif ($motivo = app(\App\Services\ContratoService::class)->bloqueoEdificio($equipo->edificio)) {
                        $fallar($motivo);
                    }
                }
            }],
            // La gravedad heredada se deduce de la criticidad; se sigue aceptando por compatibilidad.
            'gravedad' => ['nullable', 'in:Leve,Moderada,Crítica'],
            'criticidad' => ['nullable', Rule::in(array_keys(config('sofia.criticidades')))],
            'personas_atrapadas' => ['sometimes', 'boolean'],
            'descripcion_fallo' => ['required', 'string', 'max:2000'],
            'situacion' => ['sometimes', 'in:Reportado,En Proceso,Solucionado'],
            'fecha_llegada' => ['nullable', 'date'],
        ];
    }

    protected function valoresPorDefecto(): array
    {
        return ['situacion' => 'Reportado'];
    }

    /**
     * Al registrar se clasifica (criticidad sugerida si no se eligió una), se le da la prioridad del triage P1..P4
     * y se crea su visita correctiva; las P1/P2 quedan asignadas al técnico más cercano. Ver EmergenciaService.
     */
    public function store(Request $request): JsonResponse
    {
        $datos = $request->validate($this->reglas(null) + ['estado' => ['sometimes', 'boolean']]);

        // Si solo llegó la gravedad antigua, se toma como punto de partida de la criticidad.
        if (empty($datos['criticidad']) && ! empty($datos['gravedad'])) {
            $datos['criticidad'] = ['Crítica' => 'ALTA', 'Moderada' => 'MEDIA', 'Leve' => 'BAJA'][$datos['gravedad']];
        }

        $emergencia = $this->emergencias->registrar($datos, $request->user()?->id)->refresh();
        if (! $emergencia->visita_id) {
            $emergencia->setAttribute('aviso', EmergenciaService::AVISO_SIN_CONTRATO);
        }

        return $this->responder($emergencia)->setStatusCode(201);
    }

    /** Al corregir: la gravedad sigue a la criticidad y al pasar a "Solucionado" queda la hora de solución. */
    protected function datosParaGuardar(array $datos): array
    {
        if (! empty($datos['personas_atrapadas'])) {
            $datos['criticidad'] = 'CRITICA';
        }
        if (! empty($datos['criticidad'])) {
            $datos['gravedad'] = Emergencia::gravedadDe($datos['criticidad']);
            // Una sola escala: la prioridad del triage sigue a la criticidad corregida.
            $p = \App\Services\Ingenieria\PrioridadFallasService::prioridadDe($datos['criticidad']);
            $datos['prioridad'] = $p;
            $datos['objetivo_horas'] = \App\Services\Ingenieria\PrioridadFallasService::objetivoHoras($p);
        }
        // Vacío no borra: la criticidad o la gravedad que ya tenía se conservan.
        foreach (['criticidad', 'gravedad'] as $campo) {
            if (array_key_exists($campo, $datos) && empty($datos[$campo])) {
                unset($datos[$campo]);
            }
        }

        return $datos;
    }

    protected function despuesDeGuardar(Model $registro, Request $request): void
    {
        if ($registro->situacion === 'Solucionado' && ! $registro->fecha_solucion) {
            $registro->forceFill(['fecha_solucion' => now()])->save();
        } elseif ($registro->situacion !== 'Solucionado' && $registro->fecha_solucion) {
            $registro->forceFill(['fecha_solucion' => null])->save();
        }
    }

    // ------------------------------------------------------------------ despacho

    /** Emergencias abiertas por prioridad: criticidad (más grave primero) y antigüedad (más antigua primero). */
    public function bandeja(Request $request): JsonResponse
    {
        $this->soloDespacho($request);
        $ahora = now();

        return response()->json(['data' => $this->despacho->bandeja()->map(fn (Emergencia $e) => [
            'id' => $e->id, 'prioridad' => $e->prioridad, 'objetivo_horas' => $e->objetivo_horas, 'criticidad' => $e->criticidad, 'peso' => Emergencia::pesoDe($e->criticidad),
            'gravedad' => $e->gravedad, 'situacion' => $e->situacion, 'personas_atrapadas' => $e->personas_atrapadas,
            'descripcion' => $e->descripcion_fallo, 'reportada_en' => $e->created_at?->toIso8601String(),
            'minutos' => (int) $e->created_at?->diffInMinutes($ahora),
            // Contadores separados: «esperando» solo sin técnico; «en atención desde» cuando ya tiene uno.
            'esperando_min' => $e->minutosEsperando(), 'en_atencion_min' => $e->minutosEnAtencion(),
            'alerta' => $e->enAlerta(), 'alerta_supervisor_en' => $e->alerta_supervisor_en?->toIso8601String(),
            // Visita correctiva que nació de la emergencia; sin ella, el equipo no tiene contrato vigente.
            'visita_id' => $e->visita_id, 'sin_contrato' => ! $e->visita_id,
            'visita' => $e->visita ? ['id' => $e->visita->id, 'situacion' => $e->visita->situacion, 'fecha_programada' => $e->visita->fecha_programada?->toDateString()] : null,
            'equipo' => $e->equipo ? ['id' => $e->equipo->id, 'codigo' => $e->equipo->codigo, 'descripcion' => $e->equipo->descripcion, 'edificio' => $e->equipo->edificio?->denominacion, 'modelo' => $e->equipo->modelo] : null,
            'zona' => $e->equipo?->edificio?->zona?->nombre,
            'tecnico' => $e->tecnico ? ['id' => $e->tecnico->id, 'nombre' => $e->tecnico->nombre_completo] : null,
            'fecha_asignacion' => $e->fecha_asignacion?->toIso8601String(),
            'sugerencia' => [
                'criticidad' => $e->criticidad_sugerida, 'componente' => $e->componente_sugerido,
                'repuesto' => $e->insumoSugerido ? ['id' => $e->insumoSugerido->id, 'nombre' => $e->insumoSugerido->descripcion, 'stock' => (float) $e->insumoSugerido->stock_actual] : null,
                'confianza' => $e->confianza_sugerencia, 'origen' => $e->origen_sugerencia,
            ],
        ])->values()]);
    }

    /** Hasta 3 técnicos propuestos, con el motivo de cada uno. */
    public function candidatos(Request $request, string $id): JsonResponse
    {
        $this->soloDespacho($request);
        return response()->json(['data' => $this->despacho->sugerirTecnico($this->buscarRegistro($id))]);
    }

    public function asignar(Request $request, string $id): RegistroResource
    {
        $f = $request->validate(['tecnico_id' => ['required', 'integer']], ['tecnico_id.required' => 'Elige el técnico.']);

        return new RegistroResource($this->despacho->asignar($this->buscarRegistro($id), (int) $f['tecnico_id']));
    }

    /** La bandeja y los candidatos son del despacho (Secretaría, supervisor, Administrador), no del técnico de campo. */
    private function soloDespacho(Request $request): void
    {
        abort_if($request->user()?->esTecnicoDeCampo(), 403, 'El despacho de emergencias es de Secretaría y la supervisión: las tuyas están en «Mi ruta».');
    }
}
