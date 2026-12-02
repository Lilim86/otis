<?php

namespace App\Http\Controllers\Api;

use App\Models\Contrato;
use App\Models\Personal;
use App\Models\VisitaMantenimiento;
use App\Services\TableroTecnicosService;
use App\Services\ComprobanteService;
use App\Services\ContratoService;
use App\Services\CronogramaService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Cronograma e historial de mantenimiento de todos los contratos (lado de la empresa). */
class VisitaMantenimientoController extends CrudController
{
    protected string $modelo = VisitaMantenimiento::class;

    protected ?string $soloDelTecnico = 'tecnico_id';

    protected ?array $agruparPor = ['situacion', 'sofia.situaciones_visita'];

    protected array $con = ['contrato.empresa', 'contrato.edificio', 'tecnico', 'equipo:id,codigo,descripcion,edificio_id'];

    protected array $buscar = ['descripcion', 'informe'];

    protected array $filtros = ['contrato_id', 'tipo', 'situacion', 'tecnico_id', 'equipo_id', 'prioridad'];

    protected array $fechas = ['fecha_programada', 'fecha_realizada'];

    // La más nueva primero; con ?vista=proximas|atrasadas, la más cercana/antigua primero (lo ordena el scope).
    protected array $orden = [['fecha_programada', 'desc'], ['id', 'desc']];

    protected function filtrosExtra(\Illuminate\Database\Eloquent\Builder $consulta, Request $request): void
    {
        match ($request->query('vista')) {
            'proximas' => $consulta->proximas(),
            // El orden de la vista va primero (ascendente: la más urgente arriba); el de la lista queda de desempate.
            'atrasadas' => $consulta->atrasadas()->orderBy('visitas_mantenimiento.fecha_programada'),
            default => null,
        };
    }


    protected array $padres = ['contrato' => 'contrato'];

    protected function reglas(?Model $registro): array
    {
        $presencia = $registro ? ['sometimes', 'required'] : ['required'];

        return [
            'contrato_id' => [...$presencia, $this->existe('contratos'), function ($a, $v, $fallar) use ($registro) {
                // Solo un contrato aprobado (y con edificio y cliente no anulados) admite visitas nuevas.
                if ((int) $v !== (int) $registro?->contrato_id && ($motivo = app(ContratoService::class)->bloqueo(Contrato::with(['edificio', 'empresa'])->find($v)))) {
                    $fallar($motivo);
                }
            }],
            'tipo' => ['sometimes', Rule::in(['PREVENTIVO', 'CORRECTIVO'])],
            'fecha_programada' => [...$presencia, 'date', fn ($a, $v, $fallar) => $this->validarAgenda($registro, $v, $fallar)],
            'fecha_realizada' => ['nullable', 'date', 'before_or_equal:today'],
            'situacion' => ['sometimes', Rule::in(array_keys(config('sofia.situaciones_visita')))],
            // Reprogramar exige la fecha nueva (obs. 37): sin ella la visita quedaba «reprogramada» sin fecha.
            'fecha_reprogramada' => [
                Rule::requiredIf(fn () => request('situacion') === 'REPROGRAMADA' && $registro?->situacion !== 'REPROGRAMADA'),
                'nullable', 'date', 'after_or_equal:today', fn ($a, $v, $fallar) => $this->validarAgenda($registro, $v, $fallar),
            ],
            // Equipo que se revisa o que falló: obligatorio en las correctivas; debe estar cubierto por el contrato.
            'equipo_id' => [
                Rule::requiredIf(fn () => request('tipo', $registro?->tipo ?? 'PREVENTIVO') === 'CORRECTIVO' && ! $registro?->equipo_id),
                'nullable', $this->existe('equipos'), function ($a, $v, $fallar) use ($registro) {
                    $contrato = Contrato::find(request('contrato_id', $registro?->contrato_id));
                    if ($v && $contrato && ! app(ContratoService::class)->equiposDe($contrato)->contains('id', (int) $v)) {
                        $fallar('Ese equipo no está cubierto por el contrato de la visita.');
                    }
                },
            ],
            'tecnico_id' => ['nullable', $this->existe('personal'), function ($a, $v, $fallar) use ($registro) {
                // Regla única de técnico; una visita vieja puede conservar al técnico que ya tenía.
                if ($v && (int) $v !== (int) $registro?->tecnico_id && ! Personal::with('cargo')->find($v)?->esTecnico()) {
                    $fallar('Elige un técnico activo (personal con cargo técnico).');
                }
            }],
            'descripcion' => ['nullable', 'string', 'max:2000'],
            'informe' => ['nullable', 'string', 'max:4000'],
        ];
    }

    /**
     * Sincronía con Comercial y RR. HH.: la visita cae dentro de la vigencia del contrato y el técnico
     * elegido no puede pasarse del máximo de visitas por día.
     */
    private function validarAgenda(?\Illuminate\Database\Eloquent\Model $registro, mixed $fecha, \Closure $fallar): void
    {
        $contrato = Contrato::find(request('contrato_id', $registro?->contrato_id));
        $dia = \Illuminate\Support\Carbon::parse($fecha)->toDateString();
        if ($contrato && ($dia < \Illuminate\Support\Carbon::parse($contrato->fecha_inicio)->toDateString() || $dia > \Illuminate\Support\Carbon::parse($contrato->fecha_fin)->toDateString())) {
            $fallar('La fecha queda fuera de la vigencia del contrato ('.\Illuminate\Support\Carbon::parse($contrato->fecha_inicio)->format('d/m/Y').' al '.\Illuminate\Support\Carbon::parse($contrato->fecha_fin)->format('d/m/Y').').');

            return;
        }

        $tecnico = request('tecnico_id', $registro?->tecnico_id);
        $situacion = request('situacion', $registro?->situacion ?? 'PROGRAMADA');
        $maximo = (int) config('sofia.mantenimiento.max_visitas_por_dia');

        if ($tecnico && ! in_array($situacion, ['REALIZADA', 'CANCELADA'], true)) {
            $ocupadas = VisitaMantenimiento::where('tecnico_id', $tecnico)->whereDate('fecha_programada', $fecha)
                ->whereNotIn('situacion', ['REALIZADA', 'CANCELADA'])->when($registro, fn ($q) => $q->where('id', '!=', $registro->id))->count();

            if ($ocupadas >= $maximo) {
                $nombre = Personal::find($tecnico)?->nombres;
                $fallar("{$nombre} ya tiene {$ocupadas} visitas ese día (máximo {$maximo}). Elige otra fecha u otro técnico.");
            }
        }
    }

    /** Tablero del cronograma: qué técnico está en qué visita, su carga y lo que falta asignar. */
    public function tablero(Request $request, TableroTecnicosService $tablero): JsonResponse
    {
        abort_if($request->user()?->esTecnicoDeCampo(), 403, 'El cronograma de todos los técnicos es de la supervisión: tu agenda está en «Mi ruta».');
        $f = $request->validate(['desde' => ['nullable', 'date'], 'hasta' => ['nullable', 'date', 'after_or_equal:desde']]);

        return response()->json(['data' => $tablero->armar($f['desde'] ?? today()->subDays(7)->toDateString(), $f['hasta'] ?? today()->addDays(30)->toDateString())]);
    }

    /** Reparte las visitas abiertas sin técnico entre los técnicos con menos carga, respetando el máximo por día. */
    public function autoasignar(Request $request, TableroTecnicosService $tablero): JsonResponse
    {
        $f = $request->validate(['desde' => ['nullable', 'date'], 'hasta' => ['nullable', 'date', 'after_or_equal:desde']]);

        return response()->json(['data' => $tablero->autoasignar($f['desde'] ?? today()->toDateString(), $f['hasta'] ?? today()->addDays(30)->toDateString())]);
    }

    /** Una visita realizada sin fecha de realización se toma como hecha hoy. */
    protected function datosParaGuardar(array $datos): array
    {
        if (($datos['situacion'] ?? null) === 'REALIZADA' && empty($datos['fecha_realizada'])) {
            $datos['fecha_realizada'] = today()->toDateString();
        }

        // La fecha nueva pasa a ser la de la visita (el modelo guarda la anterior en fecha_programada_original).
        if (! empty($datos['fecha_reprogramada'])) {
            $datos['fecha_programada'] = $datos['fecha_reprogramada'];
            $datos['situacion'] = 'REPROGRAMADA';
        }
        unset($datos['fecha_reprogramada']);

        return $datos;
    }

    /** Genera el cronograma de 30 días hábiles de un contrato. */
    public function generar(Request $request, CronogramaService $cronograma): JsonResponse
    {
        $datos = $request->validate([
            'contrato_id' => ['required', $this->existe('contratos')],
            'regenerar' => ['nullable', 'boolean'],
            'intervalo_dias_habiles' => ['nullable', 'integer', 'min:1', 'max:365'],
        ]);

        $contrato = Contrato::with(['edificio', 'empresa'])->findOrFail($datos['contrato_id']);
        // Solo un contrato aprobado genera visitas.
        if ($motivo = app(ContratoService::class)->bloqueo($contrato)) {
            return response()->json(['message' => $motivo, 'errors' => ['contrato_id' => [$motivo]]], 422);
        }

        $visitas = $cronograma->generar($contrato, (bool) ($datos['regenerar'] ?? false), $datos['intervalo_dias_habiles'] ?? null);

        return response()->json(['data' => $visitas, 'total' => $visitas->count()], 201);
    }

    /** Informe de la visita en PDF (con la firma del cliente si ya la dio). */
    /** Personal técnico activo (regla única de técnico), para el combo «Técnico» de la visita. */
    public function tecnicos(): JsonResponse
    {
        return response()->json(['data' => \App\Models\Personal::tecnicos()->orderBy('apellidos')->orderBy('nombres')->get(['id', 'nombres', 'apellidos'])]);
    }

    /** Foto que dejó el técnico al cerrar la visita (obs. 47). */
    public function foto(string $id)
    {
        $visita = $this->buscarRegistro($id);
        abort_unless($visita->foto_path && \Illuminate\Support\Facades\Storage::exists($visita->foto_path), 404, 'Esta visita no tiene foto.');

        return \Illuminate\Support\Facades\Storage::response($visita->foto_path);
    }

    public function informe(string $id, ComprobanteService $comprobantes)
    {
        return $comprobantes->informeVisita($this->buscarRegistro($id))->stream("Informe_visita_{$id}.pdf");
    }
}
