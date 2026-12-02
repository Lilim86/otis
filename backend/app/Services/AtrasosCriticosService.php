<?php

namespace App\Services;

use App\Mail\EmergenciaAsignadaMail;
use App\Models\Emergencia;
use App\Models\User;
use App\Models\VisitaMantenimiento;
use Database\Seeders\PermisosSeeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Revisión integral – Fase 7 (obs. 48): avisa a la supervisión técnica cuando se atrasa algo que no puede esperar.
 *  - Emergencias P1/P2 abiertas que ya pasaron su tiempo objetivo (con o sin técnico).
 *  - Visitas adelantadas por riesgo de falla cuya fecha ya pasó sin realizarse.
 * Cada caso se avisa UNA vez por correo (queda la hora en alerta_atraso_en) y se lista en el panel mientras siga atrasado.
 */
class AtrasosCriticosService
{
    /** Lo que está atrasado ahora (para el panel). */
    public function pendientes(): array
    {
        return [
            'emergencias' => $this->emergencias()->map(fn (Emergencia $e) => [
                'id' => $e->id, 'prioridad' => $e->prioridad, 'edificio' => $e->equipo?->edificio?->denominacion,
                'tecnico' => $e->tecnico?->nombre_completo, 'horas' => (int) $e->created_at->diffInHours(now()), 'objetivo_horas' => $e->objetivo_horas,
            ])->values()->all(),
            'visitas' => $this->visitas()->map(fn (VisitaMantenimiento $v) => [
                'id' => $v->id, 'edificio' => $v->contrato?->edificio?->denominacion, 'tecnico' => $v->tecnico?->nombre_completo,
                'fecha_programada' => $v->fecha_programada->toDateString(), 'dias' => (int) $v->fecha_programada->diffInDays(today()),
            ])->values()->all(),
        ];
    }

    /** @return int casos avisados */
    public function avisar(bool $simular = false): int
    {
        $emergencias = $this->emergencias()->whereNull('alerta_atraso_en');
        $visitas = $this->visitas()->whereNull('alerta_atraso_en');
        $total = $emergencias->count() + $visitas->count();
        if ($simular || ! $total) {
            return $total;
        }

        $lineas = $emergencias->map(fn (Emergencia $e) => "Emergencia {$e->prioridad} #{$e->id} · {$e->equipo?->edificio?->denominacion} · ".($e->tecnico?->nombre_completo ?? 'sin técnico')." · objetivo {$e->objetivo_horas} h, van ".(int) $e->created_at->diffInHours(now()).' h')
            ->merge($visitas->map(fn (VisitaMantenimiento $v) => "Visita adelantada por riesgo #{$v->id} · {$v->contrato?->edificio?->denominacion} · ".($v->tecnico?->nombre_completo ?? 'sin técnico').' · era para el '.$v->fecha_programada->format('d/m/Y')))
            ->values()->all();

        try {
            if ($correos = $this->destinatarios()) {
                Mail::to($correos)->send(new EmergenciaAsignadaMail(
                    "Atrasos críticos: {$total} caso(s) a revisar",
                    'Hay trabajos urgentes atrasados',
                    [...$lineas, 'Revísalos en el panel principal o en la «Bandeja de emergencias».'],
                ));
            }
        } catch (Throwable $ex) {
            Log::warning('No se pudo avisar los atrasos críticos.', ['error' => $ex->getMessage()]);
        }

        $emergencias->each(fn (Emergencia $e) => $e->forceFill(['alerta_atraso_en' => now()])->saveQuietly());
        $visitas->each(fn (VisitaMantenimiento $v) => $v->forceFill(['alerta_atraso_en' => now()])->saveQuietly());

        return $total;
    }

    private function emergencias(): Collection
    {
        return Emergencia::with(['equipo.edificio', 'tecnico'])->whereIn('situacion', Emergencia::ABIERTAS)
            ->whereIn('prioridad', ['P1', 'P2'])->whereNotNull('objetivo_horas')->get()
            ->filter(fn (Emergencia $e) => $e->created_at?->copy()->addHours($e->objetivo_horas)->isPast());
    }

    private function visitas(): Collection
    {
        return VisitaMantenimiento::with(['contrato.edificio', 'tecnico'])->where('adelantada_por_riesgo', true)
            ->whereNotIn('situacion', ['REALIZADA', 'CANCELADA'])->whereDate('fecha_programada', '<', today())->get();
    }

    /** Supervisores técnicos y administradores (y el correo del gerente, si está configurado). */
    private function destinatarios(): array
    {
        return User::where('estado', true)->get()
            ->filter(fn (User $u) => $u->hasRole(PermisosSeeder::TECNICO_SUPERVISOR) || $u->hasRole('Administrador'))
            ->pluck('email')->push(config('sofia.gerente_correo'))->filter()->unique()->values()->all();
    }
}
