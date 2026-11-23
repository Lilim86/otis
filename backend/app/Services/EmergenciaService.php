<?php

namespace App\Services;

use App\Models\Contrato;
use App\Models\Emergencia;
use App\Models\Equipo;
use App\Models\VisitaMantenimiento;
use App\Services\Ingenieria\PrioridadFallasService;
use Illuminate\Support\Facades\DB;

/**
 * Un solo flujo de fallas (Revisión integral – Fase 3). Al registrar una emergencia:
 *  1. Clasificador único: prioridad P1..P4 y tiempo objetivo, componente e insumo probables (DespachoService).
 *  2. Visita CORRECTIVA del equipo dentro del contrato aprobado y vigente que lo cubre, con la fecha de atención del
 *     triage. Así entra al cronograma, a la asignación, al MTBF y a la confiabilidad.
 *  3. P1 y P2 se asignan solas al técnico más cercano (emergencia y visita quedan con el mismo técnico).
 *  4. Sin contrato vigente: la emergencia queda registrada sin visita y la Bandeja la marca «sin contrato».
 * Cuando la visita pasa a REALIZADA, la emergencia pasa a Solucionado (VisitaMantenimiento::booted).
 */
class EmergenciaService
{
    public const AVISO_SIN_CONTRATO = 'El equipo no está cubierto por un contrato aprobado y vigente: la emergencia quedó registrada sin visita. Confirma con Comercial antes de mandar un técnico.';

    public function __construct(private DespachoService $despacho, private PrioridadFallasService $triage) {}

    public function registrar(array $datos, ?int $usuarioId): Emergencia
    {
        return DB::transaction(function () use ($datos, $usuarioId) {
            $e = new Emergencia($datos + ['situacion' => 'Reportado']);
            $e->setRelation('equipo', Equipo::with('edificio')->find($datos['equipo_id']));
            $this->despacho->clasificar($e)->save();
            $senales = $this->despacho->ultima['senales'] ?? [];

            $contrato = $this->contratoVigente($e->equipo);
            if (! $contrato) {
                return $e;
            }

            $visita = VisitaMantenimiento::create([
                'contrato_id' => $contrato->id, 'tipo' => 'CORRECTIVO', 'situacion' => 'SOLICITADA', 'equipo_id' => $e->equipo_id,
                'fecha_programada' => $this->triage->fechaAtencion($e->prioridad, null)->toDateString(),
                'descripcion' => "[EMERGENCIA #{$e->id}] ".($e->personas_atrapadas ? '[PERSONAS ATRAPADAS] ' : '').$e->descripcion_fallo,
                'solicitada_por' => $usuarioId,
                'prioridad' => $e->prioridad, 'objetivo_respuesta_en' => $e->created_at->copy()->addHours($e->objetivo_horas),
                'motivo_prioridad' => $senales ? 'Detectado: '.implode(', ', $senales) : 'Sin señales de gravedad',
            ]);
            $e->forceFill(['visita_id' => $visita->id])->save();
            $e->setRelation('visita', $visita);

            if (in_array($e->prioridad, ['P1', 'P2'], true) && ($tecnico = $this->triage->tecnicoMasCercano($visita->load('contrato.edificio')))) {
                $this->despacho->aplicarAsignacion($e, $tecnico, automatica: true);
            }

            return $e;
        });
    }

    /**
     * Emergencias ya registradas sin visita: se les crea la correctiva (si el equipo tiene contrato vigente) con la
     * situación que corresponde, y las P1/P2 abiertas sin técnico se asignan al más cercano.
     *
     * @return array{visitas: int, asignadas: int, sin_contrato: int}
     */
    public function completarPendientes(): array
    {
        $r = ['visitas' => 0, 'asignadas' => 0, 'sin_contrato' => 0];

        foreach (Emergencia::with('equipo.edificio')->whereNull('visita_id')->whereNotNull('equipo_id')->orderBy('id')->get() as $e) {
            DB::transaction(function () use ($e, &$r) {
                if (! $e->prioridad) {
                    $this->despacho->clasificar($e)->save();
                }
                $contrato = $this->contratoVigente($e->equipo);
                if (! $contrato) {
                    $r['sin_contrato']++;

                    return;
                }
                $situacion = match ($e->situacion) {
                    'Solucionado' => 'REALIZADA',
                    'En Proceso' => $e->fecha_llegada ? 'EN_CURSO' : 'SOLICITADA',
                    default => 'SOLICITADA',
                };
                $visita = new VisitaMantenimiento([
                    'contrato_id' => $contrato->id, 'tipo' => 'CORRECTIVO', 'situacion' => $situacion, 'equipo_id' => $e->equipo_id,
                    'fecha_programada' => $e->created_at->toDateString(), 'tecnico_id' => $e->tecnico_id,
                    'fecha_realizada' => $situacion === 'REALIZADA' ? ($e->fecha_solucion ?? $e->updated_at)->toDateString() : null,
                    'iniciada_en' => $e->fecha_llegada,
                    'descripcion' => "[EMERGENCIA #{$e->id}] ".($e->personas_atrapadas ? '[PERSONAS ATRAPADAS] ' : '').$e->descripcion_fallo,
                    'informe' => $situacion === 'REALIZADA' ? 'Atención de emergencia (registrada antes del flujo único de fallas).' : null,
                    'prioridad' => $e->prioridad, 'objetivo_respuesta_en' => $e->created_at->copy()->addHours((int) $e->objetivo_horas),
                    'motivo_prioridad' => 'Emergencia registrada por Secretaría',
                ]);
                // La visita nace cuando se reportó la emergencia (para medir la respuesta).
                $visita->created_at = $e->created_at;
                $visita->saveQuietly();
                $e->forceFill(['visita_id' => $visita->id])->saveQuietly();
                $r['visitas']++;

                if (in_array($e->situacion, Emergencia::ABIERTAS, true) && ! $e->tecnico_id && in_array($e->prioridad, ['P1', 'P2'], true)
                    && ($tecnico = $this->triage->tecnicoMasCercano($visita->load('contrato.edificio')))) {
                    $this->despacho->aplicarAsignacion($e->setRelation('visita', $visita), $tecnico, automatica: true);
                    $r['asignadas']++;
                }
            });
        }

        return $r;
    }

    /** Contrato aprobado y vigente hoy que cubre el equipo; si ninguno lo nombra, el del edificio que no tenga equipos cargados. */
    public function contratoVigente(?Equipo $equipo): ?Contrato
    {
        if (! $equipo?->edificio_id) {
            return null;
        }

        return Contrato::vigentes()->whereHas('equipos', fn ($q) => $q->where('equipos.id', $equipo->id))->orderByDesc('fecha_inicio')->first()
            ?? Contrato::vigentes()->where('edificio_id', $equipo->edificio_id)->whereDoesntHave('equipos')->orderByDesc('fecha_inicio')->first();
    }
}
