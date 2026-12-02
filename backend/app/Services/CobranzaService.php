<?php

namespace App\Services;

use App\Models\Cobranza;
use App\Models\CuotaContrato;
use App\Models\IngresoTesoreria;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reglas del dinero que entra (Revisión integral – Fase 4):
 *  - Solo una cobranza APR es dinero cobrado: tiene recibo oficial, factura y envío por correo, y es la única
 *    que puede dejar una cuota «Cobrada» (obs. 30).
 *  - El recibo oficial lleva un correlativo único del sistema que nace al aprobar; el número del talonario
 *    físico queda aparte como referencia (obs. 33).
 *  - Anular una cobranza aprobada reabre su cuota y anula su ingreso de Tesorería, todo junto (obs. 31).
 */
class CobranzaService
{
    /** Aprueba la cobranza: le da su número de recibo y, si con ella la cuota queda cubierta, la cierra. */
    public function aprobar(Cobranza $cobranza): Cobranza
    {
        return DB::transaction(function () use ($cobranza) {
            $cobranza->aprobar();
            $this->numerar($cobranza);
            $cobranza->forceFill(['estado' => true])->save();
            $this->recalcularCuota($cobranza->cuota);

            return $cobranza;
        });
    }

    /** Anula la cobranza (aprobada o no): su cuota vuelve a quedar pendiente y su ingreso de Tesorería se anula. */
    public function anular(Cobranza $cobranza): Cobranza
    {
        return DB::transaction(function () use ($cobranza) {
            $cobranza->anularRegistro();
            $cobranza->forceFill(['estado' => false])->save();

            IngresoTesoreria::where('cobranza_id', $cobranza->id)->where('estado_registro', '!=', 'ANL')->get()
                ->each(fn (IngresoTesoreria $i) => $i->anularRegistro());

            $this->recalcularCuota($cobranza->cuota);

            return $cobranza;
        });
    }

    /** Da el siguiente número del correlativo a una cobranza aprobada que todavía no lo tiene. */
    public function numerar(Cobranza $cobranza): string
    {
        if ($cobranza->nro_recibo) {
            return $cobranza->nro_recibo;
        }
        if ($cobranza->estado_registro !== 'APR') {
            throw ValidationException::withMessages(['nro_recibo' => 'Solo una cobranza aprobada recibe número de recibo.']);
        }

        return DB::transaction(function () use ($cobranza) {
            // Un solo correlativo para todos: se bloquea para que dos aprobaciones a la vez no tomen el mismo número.
            if (DB::getDriverName() === 'pgsql') {
                DB::statement('SELECT pg_advisory_xact_lock(4471)');
            }
            $mayor = (int) Cobranza::withTrashed()->whereNotNull('nro_recibo')->max('nro_recibo');
            $numero = str_pad((string) ($mayor + 1), 8, '0', STR_PAD_LEFT);
            $cobranza->forceFill(['nro_recibo' => $numero])->save();

            return $numero;
        });
    }

    /**
     * Numera, en orden de fecha de cobro, las cobranzas aprobadas que no tienen número, y deja su ingreso
     * de Tesorería con el mismo número. Devuelve cuántas numeró.
     */
    public function numerarPendientes(): int
    {
        $pendientes = Cobranza::where('estado_registro', 'APR')->whereNull('nro_recibo')->orderBy('fecha_cobro')->orderBy('id')->get();

        $pendientes->each(function (Cobranza $c) {
            $numero = $this->numerar($c);
            IngresoTesoreria::where('cobranza_id', $c->id)->update(['nro_recibo' => $numero]);
        });

        return $pendientes->count();
    }

    /**
     * Estado de la cuota según lo aprobado: COBRADA si lo aprobado la cubre; FACTURADA si tiene cobros
     * aprobados en parte o cobros en trámite; PENDIENTE si no tiene ninguno.
     */
    public function recalcularCuota(?CuotaContrato $cuota): void
    {
        if (! $cuota) {
            return;
        }

        $aprobado = $cuota->cobrado();
        $enTramite = $cuota->cobranzas()->where('estado_registro', 'REG')->exists();

        $estado = match (true) {
            $aprobado > 0 && $aprobado >= (float) $cuota->monto_bs - 0.001 => 'COBRADA',
            $aprobado > 0 || $enTramite => 'FACTURADA',
            default => 'PENDIENTE',
        };

        if ($cuota->estado_cuota !== $estado) {
            $cuota->update(['estado_cuota' => $estado]);
        }
    }
}
