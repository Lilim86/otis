<?php

namespace Tests\Unit;

use App\Services\Ingenieria\PrioridadFallasService;
use Tests\TestCase;

/** Caja blanca: PrioridadFallasService::clasificar() (triage P1..P4 por palabras clave y pesos). */
class TriageFallasTest extends TestCase
{
    private function triage(): PrioridadFallasService
    {
        return app(PrioridadFallasService::class);
    }

    public function test_personas_atrapadas_es_p1_con_2_horas(): void
    {
        $r = $this->triage()->clasificar('Hay personas atrapadas en la cabina');
        $this->assertSame('P1', $r['prioridad']);
        $this->assertSame(2, $r['objetivo_horas']);
    }

    public function test_equipo_detenido_es_p2(): void
    {
        $this->assertSame('P2', $this->triage()->clasificar('El ascensor está detenido')['prioridad']);
    }

    public function test_ruido_es_p3(): void
    {
        $this->assertSame('P3', $this->triage()->clasificar('Hace mucho ruido al subir')['prioridad']);
    }

    public function test_texto_sin_senales_es_p4(): void
    {
        $r = $this->triage()->clasificar('Consulta sobre el contrato');
        $this->assertSame('P4', $r['prioridad']);
        $this->assertSame(120, $r['objetivo_horas']);
    }

    public function test_urgente_sube_p4_a_p2(): void
    {
        $this->assertSame('P2', $this->triage()->clasificar('La luz del piso 3', urgente: true)['prioridad']);
    }

    public function test_tildes_y_mayusculas_no_cambian_el_resultado(): void
    {
        $this->assertSame('P1', $this->triage()->clasificar('GENTE ATASCADA, NIÑO DENTRO')['prioridad']);
    }

    public function test_varias_senales_leves_no_llegan_a_p1(): void
    {
        // ruido 3 + vibra 3 + lento 3 + golpe 3 → 3 + 9/2 = 7 → P2, no P1
        $r = $this->triage()->clasificar('ruido, vibra, lento y golpe');
        $this->assertSame('P2', $r['prioridad']);
        $this->assertSame(7, $r['puntaje']);
    }
}
