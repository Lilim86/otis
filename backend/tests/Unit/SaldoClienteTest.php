<?php

namespace Tests\Unit;

use App\Services\SaldoClienteService;
use PHPUnit\Framework\TestCase;

/** Caja blanca: SaldoClienteService::totales() (saldo vencido, por vencer y cobrado del cliente). */
class SaldoClienteTest extends TestCase
{
    private function cuota(float $saldo, bool $vencida, float $cobrado = 0, float $enTramite = 0): array
    {
        return compact('saldo', 'vencida', 'cobrado') + ['en_tramite' => $enTramite];
    }

    public function test_sin_cuotas_todo_es_cero(): void
    {
        $t = SaldoClienteService::totales(collect());
        $this->assertSame(0.0, (float) $t['por_cobrar']);
        $this->assertSame(0, $t['cuotas_pendientes']);
    }

    public function test_separa_vencido_y_por_vencer(): void
    {
        $t = SaldoClienteService::totales(collect([$this->cuota(500, true), $this->cuota(300, false)]));
        $this->assertSame(500.0, (float) $t['vencido']);
        $this->assertSame(300.0, (float) $t['por_vencer']);
        $this->assertSame(800.0, (float) $t['por_cobrar']);
    }

    public function test_cuota_pagada_no_cuenta_como_pendiente(): void
    {
        $t = SaldoClienteService::totales(collect([$this->cuota(0, false, 1000), $this->cuota(200, true, 300)]));
        $this->assertSame(1, $t['cuotas_pendientes']);
        $this->assertSame(1300.0, (float) $t['cobrado']);
    }

    public function test_en_tramite_se_informa_aparte(): void
    {
        $t = SaldoClienteService::totales(collect([$this->cuota(400, false, 0, 150)]));
        $this->assertSame(150.0, (float) $t['en_tramite']);
        $this->assertSame(400.0, (float) $t['por_cobrar']);
    }

    public function test_redondea_a_dos_decimales(): void
    {
        $t = SaldoClienteService::totales(collect([$this->cuota(0.1, true), $this->cuota(0.2, true)]));
        $this->assertSame(0.3, $t['vencido']);
    }
}
