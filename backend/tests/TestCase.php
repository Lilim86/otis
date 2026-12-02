<?php

namespace Tests;

use App\Models\Cobranza;
use App\Models\Contrato;
use App\Services\CobranzaService;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Contrato ya aprobado (APR): desde la revisión integral solo un contrato aprobado genera visitas,
     * se cobra y cuenta en el portal, el panel y los reportes. Para probar el flujo de aprobación usa Contrato::create.
     */
    protected function contratoAprobado(array $datos): Contrato
    {
        $contrato = Contrato::create($datos);
        $contrato->forceFill(['estado_registro' => 'APR'])->saveQuietly();

        return $contrato;
    }

    /**
     * Cobranza ya aprobada (APR), con su número de recibo: desde la Fase 4 solo lo aprobado cuenta como cobrado,
     * tiene factura y recibo y cierra la cuota. Para probar el flujo de aprobación usa Cobranza::create.
     */
    protected function cobranzaAprobada(array $datos): Cobranza
    {
        $cobranza = Cobranza::create($datos + ['metodo_pago' => 'EFECTIVO'])->refresh();

        return app(CobranzaService::class)->aprobar($cobranza);
    }
}
