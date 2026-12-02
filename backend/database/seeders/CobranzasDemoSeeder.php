<?php

namespace Database\Seeders;

use App\Models\Cobranza;
use App\Models\CuotaContrato;
use App\Services\CobranzaService;
use Illuminate\Database\Seeder;

/**
 * Revisión integral – Fase 4 («dinero coherente») sobre los datos demo:
 *  - Las cobranzas demo cargadas en la oficina (historial de pagos inventado) quedaron en REG aunque eran dinero
 *    ya cobrado. Se aprueban con CobranzaService, en orden de fecha, y así reciben su número de recibo.
 *  - Las de los cobradores NO se tocan: siguen su camino por Tesorería.
 *  - Al final se recalcula el estado de todas las cuotas con lo aprobado.
 * Es repetible. Ejecutar: php artisan db:seed --class=CobranzasDemoSeeder
 */
class CobranzasDemoSeeder extends Seeder
{
    public function run(): void
    {
        $servicio = app(CobranzaService::class);

        // Primero, las ya aprobadas que no tienen número (para que el correlativo empiece por ellas).
        $numeradas = $servicio->numerarPendientes();

        $aprobadas = Cobranza::where('estado_registro', 'REG')->whereNull('situacion_tesoreria')->where('cobrado_bs', '>', 0)
            ->whereHas('contrato', fn ($q) => $q->where('estado_registro', 'APR'))
            ->orderBy('fecha_cobro')->orderBy('id')->get()
            ->each(fn (Cobranza $c) => $servicio->aprobar($c))->count();

        CuotaContrato::orderBy('id')->each(fn (CuotaContrato $c) => $servicio->recalcularCuota($c));

        $this->command?->info("Cobranzas demo: {$aprobadas} aprobadas, {$numeradas} recibos numerados de las que ya estaban aprobadas.");
    }
}
