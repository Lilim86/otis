<?php

namespace Tests\Feature\Revision;

use App\Models\Contrato;
use App\Models\Edificio;
use App\Models\Empresa;
use App\Models\User;
use App\Models\VisitaMantenimiento;
use Database\Seeders\PermisosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Rediseño: estadísticas de cada pantalla y gráficos del panel principal. */
class EstadisticasPantallasTest extends TestCase
{
    use RefreshDatabase;

    public function test_las_estadisticas_siguen_los_filtros_y_exigen_permiso_de_ver(): void
    {
        $admin = User::create(['name' => 'Admin', 'username' => 'admin', 'email' => 'admin@otis.com', 'password' => 'secret123']);
        Sanctum::actingAs($admin);
        Empresa::create(['denominacion' => 'A', 'nit' => '1', 'tipo_empresa' => 'CLIENTE']);
        Empresa::create(['denominacion' => 'B', 'nit' => '2', 'tipo_empresa' => 'CLIENTE']);
        Empresa::create(['denominacion' => 'C', 'nit' => '3', 'tipo_empresa' => 'PROVEEDOR'])->forceFill(['estado_registro' => 'APR'])->save();

        $r = $this->getJson('/api/empresas/estadisticas')->assertOk()->json('data');
        $this->assertSame(3, $r['total']);
        $this->assertSame(['REG' => 2, 'APR' => 1, 'ANL' => 0], $r['por_registro']);
        $this->assertSame('tipo_empresa', $r['grupo_columna']);
        $this->assertSame(2, collect($r['grupo'])->firstWhere('valor', 'CLIENTE')['n']);
        $this->assertCount(6, $r['por_mes']);
        $this->assertSame(3, end($r['por_mes'])['n']);

        $this->assertSame(1, $this->getJson('/api/empresas/estadisticas?q=c')->json('data.total'));

        // Sin permiso de ver el módulo, tampoco ve sus estadísticas.
        config(['sofia.permisos_activos' => true]);
        $this->seed(PermisosSeeder::class);
        $tecnico = User::factory()->create();
        $tecnico->assignRole('Cliente');
        Sanctum::actingAs($tecnico);
        $this->getJson('/api/cobranzas/estadisticas')->assertForbidden();
    }

    public function test_el_panel_trae_los_graficos(): void
    {
        $admin = User::create(['name' => 'Admin', 'username' => 'admin', 'email' => 'admin@otis.com', 'password' => 'secret123']);
        Sanctum::actingAs($admin);
        $empresa = Empresa::create(['denominacion' => 'CLIENTE', 'nit' => '1', 'tipo_empresa' => 'CLIENTE']);
        $edificio = Edificio::create(['codigo_edificio' => 'E-1', 'denominacion' => 'TORRE', 'tipo_edificacion' => 'EDIFICIO_MIXTO', 'empresa_id' => $empresa->id]);
        $contrato = $this->contratoAprobado(['codigo_contrato' => 'C-1', 'empresa_id' => $empresa->id, 'edificio_id' => $edificio->id, 'fecha_inicio' => today()->subMonths(2)->toDateString(), 'fecha_fin' => today()->addMonths(2)->toDateString(), 'monto_total' => 1200]);
        VisitaMantenimiento::create(['contrato_id' => $contrato->id, 'tipo' => 'PREVENTIVO', 'situacion' => 'REALIZADA', 'fecha_programada' => today()->toDateString(), 'nro_visita' => 1]);

        $g = $this->getJson('/api/dashboard/resumen')->assertOk()->json('data.graficos');
        $this->assertCount(12, $g['cobranza_mensual']);
        $this->assertCount(4, $g['antiguedad_deuda']);
        $this->assertSame(1, array_sum(array_column($g['contratos_por_vencer'], 'n')));
        $mes = collect($g['visitas_mensual'])->firstWhere('mes', today()->format('Y-m'));
        $this->assertSame(1, $mes['realizadas']);
    }
}
