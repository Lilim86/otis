<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Insumo;
use App\Models\VisitaMantenimiento;
use App\Services\InventarioService;
use App\Services\NotificacionesClienteService;
use App\Services\UbicacionResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Vista del técnico: sus visitas del día y de los próximos días, y cerrar una con su informe. */
class TecnicoController extends Controller
{
    private const ABIERTAS = ['PROGRAMADA', 'REPROGRAMADA', 'SOLICITADA', 'EN_CURSO'];

    public function ruta(Request $request): JsonResponse
    {
        $f = $request->validate(['hasta' => ['nullable', 'date'], 'realizadas' => ['nullable', 'boolean']]);
        $hasta = $f['hasta'] ?? today()->addDays(14)->toDateString();
        $ubicacion = new UbicacionResolver;

        $consulta = VisitaMantenimiento::with(['contrato.empresa', 'contrato.edificio.contactoTecnico', 'equipo'])
            ->where('tecnico_id', $request->user()->personal_id)->whereDate('fecha_programada', '<=', $hasta);

        // Por defecto: lo pendiente (incluye lo atrasado). Con "realizadas": también el último mes cerrado.
        $f['realizadas'] ?? false
            ? $consulta->whereDate('fecha_programada', '>=', today()->subDays(30))
            : $consulta->whereIn('situacion', self::ABIERTAS);

        // Dentro de cada día, en el orden de la ruta óptima (las urgencias P1 primero).
        $visitas = $consulta->orderBy('fecha_programada')->orderByRaw("CASE WHEN prioridad = 'P1' THEN 0 ELSE 1 END")->orderByRaw('orden_ruta IS NULL, orden_ruta')->get();

        return response()->json(['data' => $visitas->map(function (VisitaMantenimiento $v) use ($ubicacion) {
            $edificio = $v->contrato->edificio;
            $u = $ubicacion->de($edificio);
            $contacto = $edificio?->contactoTecnico;

            return [
                'id' => $v->id, 'tipo' => $v->tipo, 'nro_visita' => $v->nro_visita, 'situacion' => $v->situacion,
                'orden_ruta' => $v->orden_ruta, 'prioridad' => $v->prioridad, 'objetivo_respuesta_en' => $v->objetivo_respuesta_en?->toIso8601String(),
                'fecha_programada' => $v->fecha_programada->toDateString(), 'fecha_realizada' => $v->fecha_realizada?->toDateString(),
                'iniciada_en' => $v->iniciada_en?->toIso8601String(), 'dias' => (int) today()->diffInDays($v->fecha_programada, false), 'descripcion' => $v->descripcion, 'informe' => $v->informe,
                'cliente' => $v->contrato->empresa?->denominacion, 'contrato' => $v->contrato->codigo_contrato ?? "#{$v->contrato_id}",
                'edificio' => $edificio?->denominacion, 'direccion' => collect([$u['via'], $u['zona'], $u['municipio'], $u['departamento']])->filter()->implode(', '),
                'referencia' => $edificio?->referencia_cercana, 'latitud' => $edificio?->latitud, 'longitud' => $edificio?->longitud,
                'contacto' => $contacto ? ['nombre' => $contacto->nombre_completo, 'telefono' => $contacto->telefono_celular] : null,
                'equipo_id' => $v->equipo_id, 'adelantada_por_riesgo' => $v->adelantada_por_riesgo,
                // Solo los equipos del contrato de la visita (o el de la visita, si ya lo tiene): obs. 46.
                'equipos' => $this->equiposDe($v)->map(fn ($e) => ['id' => $e->id, 'codigo' => $e->codigo, 'descripcion' => $e->descripcion, 'detalle' => trim("{$e->marca} {$e->modelo}")])->values(),
                'checklist' => $v->checklist, 'tiene_foto' => (bool) $v->foto_path, 'firmada' => $v->firma_cliente !== null, 'firmado_por' => $v->firmado_por,
            ];
        })->values()]);
    }

    /** El técnico avisa que llegó al edificio: queda "en curso" y la oficina lo ve en el cronograma. */
    public function iniciar(Request $request, string $id): JsonResponse
    {
        $visita = VisitaMantenimiento::where('tecnico_id', $request->user()->personal_id)->findOrFail($id);
        abort_unless(in_array($visita->situacion, ['PROGRAMADA', 'REPROGRAMADA', 'SOLICITADA'], true), 422, 'Esta visita no se puede iniciar.');
        abort_if(
            VisitaMantenimiento::where('tecnico_id', $visita->tecnico_id)->where('situacion', 'EN_CURSO')->exists(),
            422, 'Ya tienes otra visita en curso: termínala antes de empezar esta.'
        );

        $visita->update(['situacion' => 'EN_CURSO', 'iniciada_en' => now()]);

        return response()->json(['data' => ['id' => $visita->id, 'situacion' => 'EN_CURSO', 'iniciada_en' => $visita->iniciada_en->toIso8601String()]]);
    }

    /** Repuestos y materiales con existencias, para anotar lo que se usó en la visita. */
    public function materiales(Request $request): JsonResponse
    {
        $inventario = app(InventarioService::class);
        $bienes = Insumo::where('estado', true)->where('stock_actual', '>', 0)->where(fn ($q) => $q->whereNull('tipo_almacen')->orWhere('tipo_almacen', '!=', 'H'))->orderBy('descripcion')
            ->get(['id', 'codigo', 'descripcion', 'unidad_medida', 'stock_actual'])->map(fn ($i) => [
                'id' => $i->id, 'codigo' => $i->codigo, 'descripcion' => $i->descripcion, 'unidad' => $i->unidad_medida,
                'stock' => (float) $i->stock_actual, 'almacenes' => $inventario->existencias($i->id),
            ])->filter(fn ($i) => $i['almacenes'])->values();

        return response()->json(['data' => $bienes]);
    }

    /** Herramientas que este técnico tiene prestadas. */
    public function herramientas(Request $request): JsonResponse
    {
        $mias = collect(app(InventarioService::class)->herramientasEnPoder())->where('personal_id', $request->user()->personal_id)->values();

        return response()->json(['data' => $mias]);
    }

    public function completar(Request $request, string $id, NotificacionesClienteService $avisos, InventarioService $inventario): JsonResponse
    {
        $datos = $request->validate([
            'informe' => ['required', 'string', 'min:10', 'max:4000'],
            // Lo que se gastó en la visita: sale del almacén automáticamente.
            'equipo_id' => ['nullable', 'integer', Rule::exists('equipos', 'id')->whereNull('deleted_at')],
            'materiales' => ['nullable', 'array', 'max:30'],
            'materiales.*.insumo_id' => ['required', Rule::exists('insumos', 'id')->whereNull('deleted_at')],
            'materiales.*.almacen_id' => ['required', Rule::exists('almacenes', 'id')->whereNull('deleted_at')],
            'materiales.*.cantidad' => ['required', 'numeric', 'gt:0', 'max:999999'],
            // Checklist por equipo (obs. 47): { equipo_id: { CABINA: OK|OBSERVADO|CORREGIDO, … } }.
            'checklist' => ['nullable', 'array', 'max:20'],
            'checklist.*' => ['array'],
            'checklist.*.*' => [Rule::in(array_keys(config('sofia.checklist_visita.estados')))],
            // Firma en sitio de quien recibe el trabajo (opcional): mismas reglas que la del portal.
            'firmado_por' => ['nullable', 'required_with:firma.trazos', 'string', 'min:3', 'max:120'],
        ] + \App\Services\FirmaService::reglas('firma.', false));

        $visita = VisitaMantenimiento::where('tecnico_id', $request->user()->personal_id)->findOrFail($id);
        abort_unless(in_array($visita->situacion, self::ABIERTAS, true), 422, 'Esta visita ya no está abierta.');
        // Una correctiva se cierra diciendo qué equipo falló (de los que cubre el contrato).
        $equipoId = $visita->equipo_id ?: ($datos['equipo_id'] ?? null);
        if ($visita->tipo === 'CORRECTIVO' && ! $equipoId) {
            throw \Illuminate\Validation\ValidationException::withMessages(['equipo_id' => 'Indica qué equipo atendiste.']);
        }
        if (! $visita->equipo_id && $equipoId && ! app(\App\Services\ContratoService::class)->equiposDe($visita->contrato)->contains('id', (int) $equipoId)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['equipo_id' => 'Ese equipo no está cubierto por el contrato de la visita.']);
        }

        $checklist = $this->validarChecklist($visita, $datos['checklist'] ?? []);

        DB::transaction(function () use ($visita, $datos, $inventario, $equipoId, $checklist) {
            foreach ($datos['materiales'] ?? [] as $m) {
                $inventario->registrar([
                    'almacen_id' => $m['almacen_id'], 'insumo_id' => $m['insumo_id'], 'tipo' => 'SALIDA', 'cantidad' => $m['cantidad'],
                    'fecha' => today()->toDateString(), 'motivo' => 'CONSUMO', 'personal_id' => $visita->tecnico_id, 'visita_id' => $visita->id,
                    'referencia' => "Visita #{$visita->id}", 'costo_unitario_bs' => Insumo::find($m['insumo_id'])?->precio_compra_bs ?? 0,
                ]);
            }
            if (! empty($datos['firma']['trazos']) && $visita->firma_cliente === null) {
                $visita->forceFill(['firma_cliente' => \App\Services\FirmaService::svg($datos['firma']), 'firmado_por' => $datos['firmado_por'], 'firmado_en' => now()]);
            }
            $visita->forceFill(['checklist' => $checklist ?: null]);
            $visita->update(['situacion' => 'REALIZADA', 'fecha_realizada' => today()->toDateString(), 'informe' => $datos['informe'], 'equipo_id' => $visita->equipo_id ?: ($datos['equipo_id'] ?? null)]);
        });
        $avisos->visitaRealizada($visita);

        return response()->json(['data' => ['id' => $visita->id, 'situacion' => 'REALIZADA']]);
    }

    /** Equipos de la visita: el suyo, o los activos que cubre su contrato (nunca otros del edificio). */
    private function equiposDe(VisitaMantenimiento $v): \Illuminate\Support\Collection
    {
        return $v->equipo ? collect([$v->equipo]) : app(\App\Services\ContratoService::class)->equiposDe($v->contrato);
    }

    /**
     * La preventiva exige el checklist completo de cada equipo de la visita; en la correctiva es opcional.
     * Solo se aceptan equipos de la visita y los puntos y estados configurados.
     */
    private function validarChecklist(VisitaMantenimiento $visita, array $checklist): array
    {
        $equipos = $this->equiposDe($visita)->pluck('id')->map(fn ($id) => (int) $id);
        $puntos = array_keys(config('sofia.checklist_visita.puntos'));
        $limpio = [];
        foreach ($checklist as $equipoId => $marcas) {
            if (! $equipos->contains((int) $equipoId)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['checklist' => 'El checklist incluye un equipo que no es de esta visita.']);
            }
            $limpio[(int) $equipoId] = collect($marcas)->only($puntos)->all();
        }
        if ($visita->tipo === 'PREVENTIVO') {
            foreach ($equipos as $id) {
                if (count($limpio[$id] ?? []) < count($puntos)) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['checklist' => 'Completa el checklist de todos los equipos (cada punto: OK, observado o corregido).']);
                }
            }
        }

        return $limpio;
    }

    /** Foto opcional del trabajo (obs. 47): se sube aparte, mientras la visita está abierta o el mismo día que se cerró. */
    public function foto(Request $request, string $id): JsonResponse
    {
        $request->validate(['foto' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:6144']], ['foto.required' => 'Elige la foto.']);
        $visita = VisitaMantenimiento::where('tecnico_id', $request->user()->personal_id)->findOrFail($id);
        abort_unless(in_array($visita->situacion, self::ABIERTAS, true) || $visita->fecha_realizada?->isToday(), 422, 'Ya no se puede adjuntar una foto a esta visita.');

        if ($visita->foto_path) {
            \Illuminate\Support\Facades\Storage::delete($visita->foto_path);
        }
        $visita->forceFill(['foto_path' => $request->file('foto')->store("visitas/{$visita->id}")])->saveQuietly();

        return response()->json(['data' => ['id' => $visita->id, 'tiene_foto' => true]]);
    }

    // ------------------------------------------------------------------ emergencias (obs. 44)

    /** Sus emergencias abiertas, P1 primero: van arriba en Mi ruta. */
    public function emergencias(Request $request): JsonResponse
    {
        $ubicacion = new UbicacionResolver;
        $lista = \App\Models\Emergencia::with(['equipo.edificio.contactoTecnico', 'visita'])
            ->where('tecnico_id', $request->user()->personal_id)->whereIn('situacion', \App\Models\Emergencia::ABIERTAS)
            ->orderByRaw('prioridad IS NULL, prioridad')->orderBy('created_at')->get();

        return response()->json(['data' => $lista->map(function (\App\Models\Emergencia $e) use ($ubicacion) {
            $edificio = $e->equipo?->edificio;
            $u = $edificio ? $ubicacion->de($edificio) : [];
            $vence = $e->objetivo_horas ? $e->created_at?->copy()->addHours($e->objetivo_horas) : null;

            return [
                'id' => $e->id, 'prioridad' => $e->prioridad, 'situacion' => $e->situacion, 'personas_atrapadas' => $e->personas_atrapadas,
                'descripcion' => $e->descripcion_fallo, 'reportada_en' => $e->created_at?->toIso8601String(),
                'fecha_llegada' => $e->fecha_llegada?->toIso8601String(), 'vence_en' => $vence?->toIso8601String(), 'atrasada' => $vence?->isPast() ?? false,
                'equipo' => $e->equipo ? ['id' => $e->equipo->id, 'codigo' => $e->equipo->codigo, 'descripcion' => $e->equipo->descripcion] : null,
                'edificio' => $edificio?->denominacion, 'direccion' => collect([$u['via'] ?? null, $u['zona'] ?? null, $u['municipio'] ?? null])->filter()->implode(', '),
                'latitud' => $edificio?->latitud, 'longitud' => $edificio?->longitud,
                'contacto' => $edificio?->contactoTecnico ? ['nombre' => $edificio->contactoTecnico->nombre_completo, 'telefono' => $edificio->contactoTecnico->telefono_celular] : null,
                'visita_id' => $e->visita_id, 'visita_situacion' => $e->visita?->situacion,
            ];
        })->values()]);
    }

    /** «Llegué»: queda la hora de llegada, la emergencia pasa a «En proceso» y su visita a «en curso». */
    public function llegue(Request $request, string $id): JsonResponse
    {
        $e = $this->emergenciaPropia($request, $id);
        DB::transaction(function () use ($e) {
            $e->forceFill(['fecha_llegada' => $e->fecha_llegada ?? now(), 'situacion' => 'En Proceso'])->save();
            // La emergencia manda: aunque tenga otra visita en curso, esta queda en curso también.
            if ($e->visita && in_array($e->visita->situacion, ['PROGRAMADA', 'REPROGRAMADA', 'SOLICITADA'], true)) {
                $e->visita->update(['situacion' => 'EN_CURSO', 'iniciada_en' => now()]);
            }
        });

        return response()->json(['data' => ['id' => $e->id, 'situacion' => 'En Proceso', 'fecha_llegada' => $e->fresh()->fecha_llegada->toIso8601String()]]);
    }

    /**
     * «Cerrar con informe» de una emergencia SIN visita (equipo sin contrato vigente). Las que tienen visita se cierran
     * con el informe de su visita (completar), que además la marca «Solucionado».
     */
    public function cerrarEmergencia(Request $request, string $id): JsonResponse
    {
        $datos = $request->validate(['informe' => ['required', 'string', 'min:10', 'max:4000']]);
        $e = $this->emergenciaPropia($request, $id);
        abort_if($e->visita_id && $e->visita?->situacion !== 'REALIZADA', 422, 'Esta emergencia tiene su visita: ciérrala con el informe de la visita.');

        $e->forceFill(['situacion' => 'Solucionado', 'fecha_solucion' => now(), 'informe_cierre' => $datos['informe'], 'fecha_llegada' => $e->fecha_llegada ?? now()])->save();

        return response()->json(['data' => ['id' => $e->id, 'situacion' => 'Solucionado']]);
    }

    private function emergenciaPropia(Request $request, string $id): \App\Models\Emergencia
    {
        $e = \App\Models\Emergencia::with('visita')->where('tecnico_id', $request->user()->personal_id)->findOrFail($id);
        abort_unless(in_array($e->situacion, \App\Models\Emergencia::ABIERTAS, true), 422, 'Esta emergencia ya está cerrada.');

        return $e;
    }
}
