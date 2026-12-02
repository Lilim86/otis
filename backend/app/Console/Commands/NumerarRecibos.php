<?php

namespace App\Console\Commands;

use App\Models\CuotaContrato;
use App\Services\CobranzaService;
use Illuminate\Console\Command;

class NumerarRecibos extends Command
{
    protected $signature = 'otis:numerar-recibos';

    protected $description = 'Da el correlativo de recibo a las cobranzas aprobadas que no lo tienen y recalcula el estado de todas las cuotas con lo aprobado';

    public function handle(CobranzaService $cobranzas): int
    {
        $numeradas = $cobranzas->numerarPendientes();

        $antes = CuotaContrato::pluck('estado_cuota', 'id');
        CuotaContrato::orderBy('id')->each(fn (CuotaContrato $c) => $cobranzas->recalcularCuota($c));
        $cambiadas = CuotaContrato::pluck('estado_cuota', 'id')->filter(fn ($estado, $id) => ($antes[$id] ?? null) !== $estado)->count();

        $this->info("Recibos numerados: {$numeradas} · cuotas con estado corregido: {$cambiadas}");

        return self::SUCCESS;
    }
}
