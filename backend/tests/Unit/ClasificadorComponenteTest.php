<?php

namespace Tests\Unit;

use App\Services\Clasificador\ClasificadorPorReglas;
use ReflectionMethod;
use Tests\TestCase;

/** Caja blanca: ClasificadorPorReglas::normalizar(), componente() y confianza(). */
class ClasificadorComponenteTest extends TestCase
{
    private function privado(string $metodo, ...$args)
    {
        $m = new ReflectionMethod(ClasificadorPorReglas::class, $metodo);

        return $m->invoke(app(ClasificadorPorReglas::class), ...$args);
    }

    public function test_normalizar_quita_tildes_signos_y_espacios(): void
    {
        $this->assertSame('el nino no abre la puerta', ClasificadorPorReglas::normalizar('  ¡El NIÑO   no abre la puerta! '));
    }

    public function test_detecta_componente_puertas(): void
    {
        $this->assertSame(['PUERTAS', 2], $this->privado('componente', 'la puerta no cierra'));
    }

    public function test_detecta_componente_frenos(): void
    {
        $this->assertSame('FRENOS', $this->privado('componente', 'ruido en el freno')[0]);
    }

    public function test_sin_coincidencias_es_otro(): void
    {
        $this->assertSame(['OTRO', 0], $this->privado('componente', 'consulta general'));
    }

    public function test_confianza_sin_coincidencias_es_30(): void
    {
        $this->assertSame(30.0, $this->privado('confianza', 0));
    }

    public function test_confianza_crece_con_coincidencias(): void
    {
        $this->assertSame(75.0, $this->privado('confianza', 2)); // 55 + 2×10
    }

    public function test_confianza_tiene_tope_95(): void
    {
        $this->assertSame(95.0, $this->privado('confianza', 10));
    }
}
