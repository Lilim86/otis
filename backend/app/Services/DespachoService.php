<?php

namespace App\Services;

use App\Contracts\ClasificadorEmergencias;
use App\Mail\EmergenciaAsignadaMail;
use App\Models\Emergencia;
use App\Models\Personal;
use App\Services\Ingenieria\PrioridadFallasService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Despacho de emergencias: clasifica (criticidad, componente y repuesto probables), propone qué técnico
 * mandar y registra la asignación. La clasificación la hace la implementación de ClasificadorEmergencias
 * que esté configurada (hoy, reglas; después, el modelo de IA).
 */
class DespachoService
{
    /** Lo último que devolvió el clasificador (señales detectadas, etc.). */
    public ?array $ultima = null;

    public function __construct(private ClasificadorEmergencias $clasificador) {}

    /**
     * Guarda en la emergencia lo que dice el clasificador único: prioridad P1..P4 con su tiempo objetivo,
     * componente e insumo probables. Si la persona eligió una criticidad, esa manda (y la prioridad la sigue).
     * Personas atrapadas es siempre P1 / CRITICA.
     */
    public function clasificar(Emergencia $e): Emergencia
    {
        $s = $this->clasificador->clasificar((string) $e->descripcion_fallo, $e->equipo, (bool) $e->personas_atrapadas);

        $e->forceFill([
            'criticidad_sugerida' => $s['criticidad'],
            'componente_sugerido' => $s['componente'],
            'insumo_sugerido_id' => $s['repuesto_id'],
            'confianza_sugerencia' => $s['confianza'],
            'origen_sugerencia' => $s['origen'],
        ]);
        $e->criticidad = $e->personas_atrapadas ? 'CRITICA' : ($e->criticidad ?: $s['criticidad']);
        $e->gravedad = Emergencia::gravedadDe($e->criticidad) ?? $e->gravedad;
        $prioridad = PrioridadFallasService::prioridadDe($e->criticidad) ?? $s['prioridad'];
        $e->forceFill(['prioridad' => $prioridad, 'objetivo_horas' => PrioridadFallasService::objetivoHoras($prioridad)]);
        $this->ultima = $s;

        return $e;
    }

    /** Técnicos: la regla única (Personal activo con cargo en config('sofia.cargos_tecnicos')). */
    private function tecnicos(): Collection
    {
        return Personal::tecnicos()->with(['zonaBase', 'cargo'])->get();
    }

    /**
     * Hasta 3 técnicos para la emergencia, en este orden: (a) misma zona base que el edificio del equipo, (b) disponible,
     * (c) menos emergencias abiertas a su cargo. El stock del repuesto sugerido se informa en el motivo
     * (es el mismo almacén para todos, así que no cambia el orden).
     *
     * @return list<array{id:int, nombre:string, zona:?string, disponible:bool, misma_zona:bool, abiertas:int, motivo:string}>
     */
    public function sugerirTecnico(Emergencia $e, int $cuantos = 3): array
    {
        $e->loadMissing(['equipo.edificio.zona', 'insumoSugerido']);
        $zonaAscensor = $e->equipo?->edificio?->zona_id;
        $abiertas = Emergencia::whereIn('situacion', Emergencia::ABIERTAS)->whereNotNull('tecnico_id')->whereKeyNot($e->id)
            ->groupBy('tecnico_id')->selectRaw('tecnico_id, count(*) as n')->pluck('n', 'tecnico_id');

        $insumo = $e->insumoSugerido;
        $stock = (float) $insumo?->stock_actual;
        $notaRepuesto = match (true) {
            ! $insumo => null,
            $stock > 0 => "repuesto sugerido en almacén ({$insumo->descripcion}: ".(0 + $stock).' u.)',
            default => "sin stock de {$insumo->descripcion}: pedirlo a almacén",
        };

        return $this->tecnicos()
            ->map(function (Personal $t) use ($zonaAscensor, $abiertas, $notaRepuesto) {
                $mismaZona = $zonaAscensor !== null && $t->zona_base_id === $zonaAscensor;
                $n = (int) ($abiertas[$t->id] ?? 0);
                $motivo = collect([
                    $mismaZona ? "misma zona del equipo ({$t->zonaBase?->nombre})" : ($t->zonaBase ? "sale desde {$t->zonaBase->nombre}" : 'sin zona base registrada'),
                    $t->disponible ? 'disponible' : 'no disponible ahora',
                    $n === 0 ? 'sin emergencias abiertas' : "{$n} emergencia(s) abierta(s)",
                    $notaRepuesto,
                ])->filter()->implode(' · ');

                return [
                    'id' => $t->id, 'nombre' => $t->nombre_completo, 'zona' => $t->zonaBase?->nombre,
                    'disponible' => (bool) $t->disponible, 'misma_zona' => $mismaZona, 'abiertas' => $n,
                    'motivo' => ucfirst($motivo),
                ];
            })
            ->sortBy([['misma_zona', 'desc'], ['disponible', 'desc'], ['abiertas', 'asc'], ['nombre', 'asc']])
            ->take($cuantos)->values()->all();
    }

    /** Asigna el técnico: queda "En Proceso" con la hora de asignación y se le avisa por correo. */
    public function asignar(Emergencia $e, int $tecnicoId): Emergencia
    {
        abort_if($e->situacion === 'Solucionado', 409, 'La emergencia ya está solucionada.');
        $tecnico = $this->tecnicos()->firstWhere('id', $tecnicoId);
        if (! $tecnico) {
            throw ValidationException::withMessages(['tecnico_id' => 'Elige un técnico vigente.']);
        }

        $this->aplicarAsignacion($e, $tecnico->id);

        return $e->fresh(['equipo.edificio.zona', 'tecnico.zonaBase', 'insumoSugerido', 'visita']);
    }

    /**
     * Deja a cargo al técnico: la emergencia pasa a "En Proceso" con la hora de asignación y su visita
     * correctiva queda con el mismo técnico. El correo sale recién cuando se confirma la transacción.
     */
    public function aplicarAsignacion(Emergencia $e, int $tecnicoId, bool $automatica = false): void
    {
        DB::transaction(function () use ($e, $tecnicoId, $automatica) {
            $e->forceFill(['tecnico_id' => $tecnicoId, 'fecha_asignacion' => now(), 'situacion' => 'En Proceso'])->save();
            $e->visita?->update(['tecnico_id' => $tecnicoId, 'asignada_automaticamente' => $automatica]);
        });

        DB::afterCommit(fn () => $this->avisar($e->fresh(['equipo.edificio.zona', 'tecnico.usuario'])));
    }

    /** El correo no debe frenar el despacho: si falla, queda en el log. */
    private function avisar(Emergencia $e): void
    {
        $correo = $e->tecnico?->usuario?->email ?: $e->tecnico?->correo;
        if (! $correo) {
            return;
        }
        $criticidad = config("sofia.criticidades.{$e->criticidad}.etiqueta", $e->criticidad);

        try {
            Mail::to($correo)->send(new EmergenciaAsignadaMail(
                "Emergencia {$criticidad}: {$e->equipo?->edificio?->denominacion}",
                "Se te asignó una emergencia {$criticidad}",
                array_filter([
                    "Equipo {$e->equipo?->codigo} · {$e->equipo?->edificio?->denominacion}".($e->equipo?->edificio?->zona ? " (zona {$e->equipo->edificio->zona->nombre})" : ''),
                    "Falla reportada: {$e->descripcion_fallo}",
                    $e->personas_atrapadas ? 'HAY PERSONAS ATRAPADAS: ve de inmediato.' : null,
                    $e->componente_sugerido ? 'Componente probable: '.config("sofia.componentes.{$e->componente_sugerido}") : null,
                ]),
            ));
        } catch (Throwable $ex) {
            Log::warning('No se pudo avisar al técnico de la emergencia.', ['emergencia' => $e->id, 'error' => $ex->getMessage()]);
        }
    }

    /** Bandeja: emergencias abiertas, de P1 a P4, y dentro de cada una la más antigua primero. */
    public function bandeja(): Collection
    {
        return Emergencia::with(['equipo.edificio.zona', 'tecnico.zonaBase', 'insumoSugerido', 'visita'])
            ->whereIn('situacion', Emergencia::ABIERTAS)
            ->orderByRaw("CASE WHEN prioridad IS NULL THEN 9 ELSE CAST(SUBSTR(prioridad, 2, 1) AS INTEGER) END")
            ->orderBy('created_at')->orderBy('id')
            ->get();
    }
}
