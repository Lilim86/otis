<?php

namespace Tests\Feature\Api;

use App\Models\Almacen;
use App\Models\Ascensor;
use App\Models\Contrato;
use App\Models\Departamento;
use App\Models\Edificio;
use App\Models\Empresa;
use App\Models\Equipo;
use App\Models\Insumo;
use App\Models\MovimientoAlmacen;
use App\Models\Municipio;
use App\Models\OrdenMantenimiento;
use App\Models\Pais;
use App\Models\Provincia;
use App\Models\Repuesto;
use App\Models\User;
use App\Models\Zona;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RecursosApiTest extends TestCase
{
    use RefreshDatabase;

    /** Módulos obsoletos (Fase 1): solo listado y detalle del histórico. */
    private const OBSOLETOS = ['ascensores', 'mantenimientos', 'repuestos'];

    private const RECURSOS = [
        'usuarios', 'paises', 'departamentos', 'provincias', 'municipios', 'zonas', 'vias-acceso',
        'clasificadores-tecnicos', 'emergencias', 'equipos',
        'ordenes-mantenimiento', 'cargos', 'profesiones', 'personal', 'empresas', 'edificios',
        'contratos', 'insumos', 'bancos', 'cuentas-bancarias', 'cobranzas',
    ];

    private function ingresar(): User
    {
        $usuario = User::create(['name' => 'Admin', 'username' => 'admin', 'email' => 'admin@otis.com', 'password' => 'secret123']);
        Sanctum::actingAs($usuario);

        return $usuario;
    }

    private function zona(): Zona
    {
        $pais = Pais::create(['nombre' => 'Bolivia']);
        $departamento = Departamento::create(['nombre' => 'La Paz', 'pais_id' => $pais->id]);
        $provincia = Provincia::create(['nombre' => 'Murillo', 'departamento_id' => $departamento->id]);
        $municipio = Municipio::create(['nombre' => 'La Paz', 'provincia_id' => $provincia->id]);

        return Zona::create(['nombre' => 'Sopocachi', 'municipio_id' => $municipio->id]);
    }

    public function test_todas_las_rutas_exigen_autenticacion(): void
    {
        foreach (self::RECURSOS as $recurso) {
            $this->getJson("/api/{$recurso}")->assertUnauthorized();
            $this->postJson("/api/{$recurso}", [])->assertUnauthorized();
        }

        foreach (self::OBSOLETOS as $recurso) {
            $this->getJson("/api/{$recurso}")->assertUnauthorized();
        }

        $this->getJson('/api/dashboard/resumen')->assertUnauthorized();
        $this->getJson('/api/reportes/kardex')->assertUnauthorized();
    }

    public function test_los_modulos_obsoletos_son_solo_de_lectura(): void
    {
        $this->ingresar();
        $ascensor = Ascensor::create(['codigo' => 'ASC-OLD', 'cliente_edificio' => 'Torre', 'zona_id' => $this->zona()->id]);
        $repuesto = Repuesto::create(['codigo_parte' => 'R-OLD', 'nombre' => 'Cable', 'stock' => 3, 'precio' => 5, 'ubicacion_almacen' => 'A1']);

        foreach (self::OBSOLETOS as $recurso) {
            $this->getJson("/api/{$recurso}")->assertOk();
            $this->postJson("/api/{$recurso}", [])->assertStatus(405);
            $this->getJson("/api/{$recurso}/papelera")->assertNotFound();
        }
        $this->getJson("/api/ascensores/{$ascensor->id}")->assertOk()->assertJsonPath('data.codigo', 'ASC-OLD');
        $this->putJson("/api/ascensores/{$ascensor->id}", [])->assertStatus(405);
        $this->deleteJson("/api/repuestos/{$repuesto->id}")->assertStatus(405);
        $this->assertNotSoftDeleted('repuestos', ['id' => $repuesto->id]);
    }

    public function test_todos_los_listados_responden(): void
    {
        $this->ingresar();

        foreach (self::RECURSOS as $recurso) {
            $this->getJson("/api/{$recurso}")->assertOk()->assertJsonStructure(['data', 'meta']);
            $this->getJson("/api/{$recurso}?all=1")->assertOk()->assertJsonStructure(['data']);
        }
    }

    public function test_crud_completo_de_paises(): void
    {
        $admin = $this->ingresar();

        $id = $this->postJson('/api/paises', ['nombre' => 'Bolivia', 'codigo_iso' => 'BO'])
            ->assertCreated()
            ->assertJsonPath('data.estado', true)
            ->assertJsonPath('data.creado_por', $admin->id)
            ->json('data.id');

        $this->postJson('/api/paises', ['nombre' => 'Bolivia'])
            ->assertUnprocessable()->assertJsonValidationErrors('nombre');

        $this->patchJson("/api/paises/{$id}", ['codigo_iso' => 'BOL'])
            ->assertOk()->assertJsonPath('data.codigo_iso', 'BOL')->assertJsonPath('data.nombre', 'Bolivia');

        $this->putJson("/api/paises/{$id}", ['nombre' => 'Bolivia', 'codigo_iso' => 'BO', 'estado' => false])
            ->assertOk()->assertJsonPath('data.estado', false);

        Pais::create(['nombre' => 'Peru']);
        $this->getJson('/api/paises?estado=1')->assertJsonCount(1, 'data');
        $this->getJson('/api/paises?q=PER')->assertJsonCount(1, 'data');

        $this->deleteJson("/api/paises/{$id}")->assertNoContent();
        $this->assertSoftDeleted('paises', ['id' => $id]);
        $this->getJson("/api/paises/{$id}")->assertNotFound();
    }

    public function test_relaciones_se_validan_y_se_devuelven(): void
    {
        $this->ingresar();
        $pais = Pais::create(['nombre' => 'Bolivia']);

        $this->postJson('/api/departamentos', ['nombre' => 'La Paz', 'pais_id' => 999])
            ->assertUnprocessable()->assertJsonValidationErrors('pais_id');

        $this->postJson('/api/departamentos', ['nombre' => 'La Paz', 'pais_id' => $pais->id])
            ->assertCreated()->assertJsonPath('data.pais.nombre', 'Bolivia');

        $this->getJson("/api/departamentos?pais_id={$pais->id}")->assertJsonCount(1, 'data');
        $this->getJson('/api/departamentos?pais_id=999')->assertJsonCount(0, 'data');
    }

    public function test_cobranza_nueva_nace_pendiente(): void
    {
        $this->ingresar();
        $contrato = $this->contratoAprobado([
            'empresa_id' => Empresa::create(['denominacion' => 'ACME', 'nit' => '1', 'tipo_empresa' => 'CLIENTE'])->id,
            'edificio_id' => Edificio::create(['codigo_edificio' => '10101-0', 'denominacion' => 'Casa', 'tipo_edificacion' => 'Edificio'])->id,
            'fecha_inicio' => '2026-01-01', 'fecha_fin' => '2026-12-31', 'monto_total' => 1000,
        ]);

        $this->postJson('/api/cobranzas', [
            'contrato_id' => $contrato->id, 'concepto' => '1RA CUOTA', 'monto_facturado' => 500, 'fecha_cobro' => '2026-02-01', 'metodo_pago' => 'EFECTIVO',
        ])->assertCreated()->assertJsonPath('data.estado', false)->assertJsonPath('data.contrato.empresa.denominacion', 'ACME');

        $this->postJson('/api/contratos', [
            'empresa_id' => $contrato->empresa_id, 'edificio_id' => $contrato->edificio_id,
            'fecha_inicio' => '2026-05-01', 'fecha_fin' => '2026-01-01', 'monto_total' => 10,
        ])->assertUnprocessable()->assertJsonValidationErrors('fecha_fin');
    }

    private function equipo(): Equipo
    {
        $edificio = Edificio::create(['codigo_edificio' => 'E-1', 'denominacion' => 'Torre', 'tipo_edificacion' => 'OFICINAS', 'zona_id' => $this->zona()->id]);

        return Equipo::create(['codigo' => 'ASC-001', 'descripcion' => 'Ascensor de pasajeros', 'edificio_id' => $edificio->id]);
    }

    /** Almacén de repuestos con saldo inicial de un insumo (cargado en el kárdex). */
    private function insumoConSaldo(float $cantidad): array
    {
        $almacen = Almacen::create(['codigo' => 'ALM-R', 'nombre' => 'Repuestos', 'tipo_almacen' => 'R']);
        $insumo = Insumo::create(['codigo' => 'R-1', 'descripcion' => 'Cable', 'tipo' => 'REPUESTO']);
        app(\App\Services\InventarioService::class)->registrar(['almacen_id' => $almacen->id, 'insumo_id' => $insumo->id, 'tipo' => 'INGRESO', 'cantidad' => $cantidad, 'fecha' => '2026-10-01', 'motivo' => 'INICIAL']);

        return [$almacen, $insumo];
    }

    public function test_emergencia_usa_equipo_y_nace_reportada(): void
    {
        $this->ingresar();
        $equipo = $this->equipo();

        $this->postJson('/api/emergencias', [
            'equipo_id' => $equipo->id, 'gravedad' => 'Crítica', 'descripcion_fallo' => 'Atrapamiento',
        ])->assertCreated()
            ->assertJsonPath('data.situacion', 'Reportado')
            ->assertJsonPath('data.equipo.edificio.zona.nombre', 'Sopocachi');

        $this->postJson('/api/emergencias', [
            'equipo_id' => $equipo->id, 'gravedad' => 'Rara', 'descripcion_fallo' => 'x',
        ])->assertUnprocessable()->assertJsonValidationErrors('gravedad');
        // Ya no se registran emergencias sobre la tabla vieja de ascensores.
        $this->postJson('/api/emergencias', ['descripcion_fallo' => 'x'])->assertJsonValidationErrors('equipo_id');
    }

    public function test_finalizar_orden_saca_el_insumo_del_almacen(): void
    {
        $this->ingresar();
        $equipo = $this->equipo();
        [$almacen, $insumo] = $this->insumoConSaldo(10);
        // Un repuesto viejo con el mismo código: ya no se toca su stock.
        $viejo = Repuesto::create(['codigo_parte' => 'R-1', 'nombre' => 'Cable', 'stock' => 10, 'precio' => 5, 'ubicacion_almacen' => 'A1']);

        $id = $this->postJson('/api/ordenes-mantenimiento', [
            'codigo_orden' => 'OT-1', 'equipo_id' => $equipo->id, 'fecha_programada' => '2026-10-12',
            'descripcion_trabajo' => 'Cambio de cable', 'insumo_id' => $insumo->id, 'almacen_id' => $almacen->id, 'cantidad_utilizada' => 4,
        ])->assertCreated()->assertJsonPath('data.situacion', 'Pendiente')->assertJsonPath('data.equipo_ascensor', 'ASC-001')->json('data.id');

        $this->postJson('/api/ordenes-mantenimiento', ['codigo_orden' => 'OT-X', 'equipo_id' => $equipo->id, 'fecha_programada' => '2026-10-12', 'descripcion_trabajo' => 'x', 'insumo_id' => $insumo->id])
            ->assertJsonValidationErrors('almacen_id');
        $this->putJson("/api/ordenes-mantenimiento/{$id}", [
            'codigo_orden' => 'OT-1', 'equipo_id' => $equipo->id, 'fecha_programada' => '2026-10-12',
            'descripcion_trabajo' => 'x', 'situacion' => 'Finalizado',
        ])->assertUnprocessable()->assertJsonValidationErrors('situacion');

        $this->postJson("/api/ordenes-mantenimiento/{$id}/finalizar")
            ->assertOk()->assertJsonPath('data.situacion', 'Finalizado');
        $this->assertEquals(6, $insumo->fresh()->stock_actual);
        $salida = MovimientoAlmacen::where('tipo', 'SALIDA')->sole();
        $this->assertSame(['Orden OT-1', 'CONSUMO', $almacen->id], [$salida->referencia, $salida->motivo, $salida->almacen_id]);
        $this->assertSame(10, $viejo->fresh()->stock);

        // Finalizar dos veces no descuenta dos veces.
        $this->postJson("/api/ordenes-mantenimiento/{$id}/finalizar")->assertOk();
        $this->assertEquals(6, $insumo->fresh()->stock_actual);
        $this->assertSame(1, MovimientoAlmacen::where('tipo', 'SALIDA')->count());
    }

    public function test_finalizar_sin_saldo_o_sin_almacen_no_cambia_nada(): void
    {
        $this->ingresar();
        $equipo = $this->equipo();
        [$almacen, $insumo] = $this->insumoConSaldo(1);
        $base = ['equipo_id' => $equipo->id, 'equipo_ascensor' => 'ASC-001', 'fecha_programada' => '2026-10-12', 'situacion' => 'Pendiente', 'descripcion_trabajo' => 'x', 'insumo_id' => $insumo->id, 'cantidad_utilizada' => 5];
        $sinSaldo = OrdenMantenimiento::create(['codigo_orden' => 'OT-2', 'almacen_id' => $almacen->id] + $base);
        $sinAlmacen = OrdenMantenimiento::create(['codigo_orden' => 'OT-3'] + $base);

        $this->postJson("/api/ordenes-mantenimiento/{$sinSaldo->id}/finalizar")->assertUnprocessable()->assertJsonValidationErrors('cantidad');
        $this->postJson("/api/ordenes-mantenimiento/{$sinAlmacen->id}/finalizar")->assertUnprocessable()->assertJsonValidationErrors('almacen_id');

        $this->assertSame(['Pendiente', 'Pendiente'], [$sinSaldo->fresh()->situacion, $sinAlmacen->fresh()->situacion]);
        $this->assertEquals(1, $insumo->fresh()->stock_actual);
        $this->assertSame(0, MovimientoAlmacen::where('tipo', 'SALIDA')->count());
    }

    public function test_dashboard_resumen(): void
    {
        Http::fake(['open.er-api.com/*' => Http::response(['rates' => ['BOB' => 6.96]])]);
        $this->ingresar();
        Edificio::create(['codigo_edificio' => '10101-0', 'denominacion' => 'Casa', 'tipo_edificacion' => 'Edificio']);

        $this->getJson('/api/dashboard/resumen')->assertOk()->assertJson(['data' => [
            'total_edificios' => 1, 'total_equipos' => 0, 'total_contratos' => 0, 'monto_contratos' => 0, 'dolar_bob' => 6.96,
        ]]);
    }

    public function test_dashboard_funciona_sin_el_servicio_de_tipo_de_cambio(): void
    {
        Http::fake(['open.er-api.com/*' => Http::response([], 500)]);
        $this->ingresar();

        $this->getJson('/api/dashboard/resumen')->assertOk()->assertJsonPath('data.dolar_bob', null);
    }

    public function test_kardex_devuelve_un_pdf(): void
    {
        $this->ingresar();

        $this->get('/api/reportes/kardex', ['Accept' => 'application/pdf'])
            ->assertOk()->assertHeader('content-type', 'application/pdf');
    }
}
