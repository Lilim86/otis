<?php

namespace Tests;

use App\Models\Contrato;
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
}
