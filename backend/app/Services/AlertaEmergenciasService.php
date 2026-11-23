<?php

namespace App\Services;

use App\Mail\EmergenciaAsignadaMail;
use App\Models\Emergencia;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Emergencias que ya pasaron la mitad de su tiempo objetivo sin técnico: se avisa UNA vez a quienes pueden asignar
 * (permiso emergencias.asignar: Secretaría, supervisor técnico, Administrador) y queda la hora del aviso.
 */
class AlertaEmergenciasService
{
    /** @return int emergencias avisadas */
    public function avisar(bool $simular = false): int
    {
        $pendientes = Emergencia::with('equipo.edificio')->whereIn('situacion', Emergencia::ABIERTAS)
            ->whereNull('tecnico_id')->whereNull('alerta_supervisor_en')->whereNotNull('objetivo_horas')->get()
            ->filter(fn (Emergencia $e) => $e->enAlerta());

        if ($simular || $pendientes->isEmpty()) {
            return $pendientes->count();
        }

        $correos = $this->destinatarios();
        foreach ($pendientes as $e) {
            $minutos = $e->minutosEsperando();
            try {
                if ($correos) {
                    Mail::to($correos)->send(new EmergenciaAsignadaMail(
                        "Emergencia {$e->prioridad} sin técnico: {$e->equipo?->edificio?->denominacion}",
                        "Emergencia {$e->prioridad} sin técnico hace ".intdiv($minutos, 60).' h '.($minutos % 60).' min',
                        array_filter([
                            "Equipo {$e->equipo?->codigo} · {$e->equipo?->edificio?->denominacion}",
                            "Falla: {$e->descripcion_fallo}",
                            "Tiempo objetivo: {$e->objetivo_horas} h. Ya pasó la mitad sin técnico asignado.",
                            $e->personas_atrapadas ? 'HAY PERSONAS ATRAPADAS.' : null,
                            'Asígnala desde la «Bandeja de emergencias».',
                        ]),
                    ));
                }
            } catch (Throwable $ex) {
                Log::warning('No se pudo avisar la emergencia sin técnico.', ['emergencia' => $e->id, 'error' => $ex->getMessage()]);
            }
            $e->forceFill(['alerta_supervisor_en' => now()])->saveQuietly();
        }

        return $pendientes->count();
    }

    /** Correos de quienes pueden asignar emergencias (y el del gerente, si está configurado). */
    private function destinatarios(): array
    {
        $usuarios = User::where('estado', true)->get()->filter(fn (User $u) => $u->can('emergencias.asignar') || $u->hasRole('Administrador'));

        return $usuarios->pluck('email')->push(config('sofia.gerente_correo'))->filter()->unique()->values()->all();
    }
}
