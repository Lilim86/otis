<?php

namespace Tests\Unit;

use App\Services\Ingenieria\RutasService;
use Tests\TestCase;

/** Caja blanca: RutasService::km(), largo(), minutos() y optimizar() (vecino más cercano + 2-opt). */
class RutasTecnicoTest extends TestCase
{
    public function test_distancia_a_si_mismo_es_cero(): void
    {
        $this->assertSame(0.0, RutasService::km([-16.5, -68.13], [-16.5, -68.13]));
    }

    public function test_distancia_aplica_factor_de_calles(): void
    {
        // 0,01° de latitud ≈ 1,112 km en línea recta × 1,35 ≈ 1,50 km
        $this->assertEqualsWithDelta(1.50, RutasService::km([-16.50, -68.13], [-16.51, -68.13]), 0.01);
    }

    public function test_ruta_vacia_mide_cero(): void
    {
        $this->assertSame(0.0, RutasService::largo([]));
    }

    public function test_minutos_suma_manejo_y_servicio(): void
    {
        // 18 km a 18 km/h = 60 min + 2 visitas × 75 min = 210 min
        $this->assertSame(210.0, RutasService::minutos(18, 2));
    }

    public function test_optimizar_no_alarga_la_ruta(): void
    {
        $puntos = [[-16.54, -68.08], [-16.49, -68.14], [-16.53, -68.09], [-16.50, -68.13]];
        $orden = RutasService::optimizar($puntos);
        $this->assertEqualsCanonicalizing([0, 1, 2, 3], $orden);
        $this->assertLessThanOrEqual(RutasService::largo($puntos), RutasService::largo(array_map(fn ($i) => $puntos[$i], $orden)));
    }

    public function test_optimizar_con_un_punto(): void
    {
        $this->assertSame([0], RutasService::optimizar([[-16.5, -68.1]]));
    }
}
