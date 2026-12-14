<?php

namespace Tests\Feature\Revision;

use App\Models\Almacen;
use App\Models\Cargo;
use App\Models\Cita;
use App\Models\Contrato;
use App\Models\Edificio;
use App\Models\Empresa;
use App\Models\Insumo;
use App\Models\Persona;
use App\Models\Personal;
use App\Models\Profesion;
use App\Models\User;
use App\Services\CobradorService;
use Database\Seeders\PermisosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Revisión integral – Fase 5: pantallas, roles y detalles (obs. 17, 27, 28, 34, 35, 55, 56, 58–60). */
class Fase5PantallasRolesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::create(['name' => 'Admin', 'username' => 'admin', 'email' => 'admin@otis.com', 'password' => 'secret123']);
        Sanctum::actingAs($this->admin);
    }

    private function conRol(string $rol, array $extra = []): User
    {
        config(['sofia.permisos_activos' => true]);
        $this->seed(PermisosSeeder::class);
        $u = User::factory()->create($extra);
        $u->assignRole($rol);
        Sanctum::actingAs($u);

        return $u;
    }

    public function test_prestamo_y_devolucion_solo_de_herramientas(): void
    {
        $tecnico = Personal::create(['ci' => 'T1', 'nombres' => 'Rosa', 'apellidos' => 'Apaza', 'cargo_id' => Cargo::create(['nombre' => 'TECNICO'])->id, 'profesion_id' => Profesion::create(['nombre' => 'X'])->id]);
        $almacenM = Almacen::create(['codigo' => 'M1', 'nombre' => 'MATERIALES', 'tipo_almacen' => 'M']);
        $almacenH = Almacen::create(['codigo' => 'H1', 'nombre' => 'HERRAMIENTAS', 'tipo_almacen' => 'H']);
        $poxilina = Insumo::create(['codigo' => 'MAT-1', 'descripcion' => 'Poxilina', 'tipo' => 'MATERIAL', 'stock_actual' => 0]);
        $llave = Insumo::create(['codigo' => 'HER-1', 'descripcion' => 'Llave', 'tipo' => 'HERRAMIENTA', 'stock_actual' => 0]);
        $mov = fn (Almacen $a, Insumo $i, string $tipo, string $motivo, float $cant) => $this->postJson('/api/movimientos-almacen', [
            'almacen_id' => $a->id, 'insumo_id' => $i->id, 'tipo' => $tipo, 'motivo' => $motivo, 'cantidad' => $cant, 'costo_unitario_bs' => 5,
            'fecha' => today()->toDateString(), 'personal_id' => in_array($motivo, ['PRESTAMO', 'DEVOLUCION', 'CONSUMO'], true) ? $tecnico->id : null,
        ]);

        $mov($almacenM, $poxilina, 'INGRESO', 'INICIAL', 50)->assertCreated();
        $mov($almacenM, $poxilina, 'SALIDA', 'PRESTAMO', 20)->assertUnprocessable()->assertJsonValidationErrors('motivo');
        $mov($almacenM, $poxilina, 'SALIDA', 'CONSUMO', 20)->assertCreated(); // el material sale como consumo

        $mov($almacenH, $llave, 'INGRESO', 'INICIAL', 3)->assertCreated();
        $mov($almacenH, $llave, 'SALIDA', 'PRESTAMO', 1)->assertCreated();

        $enPoder = collect($this->getJson('/api/movimientos-almacen/herramientas-en-poder')->assertOk()->json('data'));
        $this->assertSame(['Llave'], $enPoder->pluck('herramienta')->all());
    }

    public function test_gerencia_ve_todo_y_los_avisos_de_citas_pero_no_modifica(): void
    {
        $this->conRol('Gerencia');

        $this->getJson('/api/citas/notificaciones')->assertOk();
        $this->getJson('/api/contratos')->assertOk();
        $this->getJson('/api/cobranzas')->assertOk();
        $this->getJson('/api/ingenieria/confiabilidad')->assertStatus(200);
        $this->postJson('/api/empresas', ['denominacion' => 'X'])->assertForbidden();
        // Los reportes se abren a quien ve el módulo (antes daban 403 a todos menos al super admin).
        $this->getJson('/api/reportes/cobranzas')->assertUnprocessable(); // pasa el permiso; falta solo agrupar_por
        $this->getJson('/api/pedidos-catalogo/estadisticas')->assertOk();
        // Ingeniería: la ve, pero no aplica rutas ni asignaciones.
        $this->postJson('/api/ingenieria/rutas/aplicar', [])->assertForbidden();

        // Un rol cualquiera (Comercial) no recibe los avisos del gerente.
        $this->conRol('Comercial');
        $this->getJson('/api/citas/notificaciones')->assertForbidden();
    }

    public function test_cobranzas_las_operan_financiero_y_cobrador_comercial_solo_las_ve(): void
    {
        $this->conRol('Comercial');
        $this->getJson('/api/cobranzas')->assertOk();
        $this->postJson('/api/cobranzas', [])->assertForbidden();

        $this->conRol('Financiero');
        $this->postJson('/api/cobranzas', [])->assertUnprocessable(); // tiene permiso: falla solo la validación

        // contratos-tecnicos es de RRHH, ya no del rol Técnico.
        $this->conRol('Técnico supervisor');
        $this->postJson('/api/contratos-tecnicos', [])->assertForbidden();
        $this->conRol('Recursos Humanos');
        $this->postJson('/api/contratos-tecnicos', [])->assertUnprocessable();
    }

    public function test_el_cobrador_queda_como_personal_sin_volverse_tecnico_y_el_usuario_dice_a_que_esta_vinculado(): void
    {
        $this->seed(PermisosSeeder::class);
        $persona = Persona::create(['tipo_documento' => 'CI', 'numero_documento' => 'COB-9', 'primer_apellido' => 'Rojas', 'nombres' => 'Ana', 'tipo_persona' => 'COBRADOR', 'telefono_celular' => '70000000', 'correo_personal' => 'c@example.com']);
        $cobrador = User::factory()->create(['persona_id' => $persona->id]);
        $cobrador->assignRole('Cobrador');

        $personal = app(CobradorService::class)->enlazarPersonal($cobrador);
        $this->assertSame('COBRADOR', $personal->cargo->nombre);
        $this->assertSame($personal->id, $cobrador->fresh()->personal_id);
        $this->assertFalse($cobrador->fresh()->esTecnico());
        $this->assertTrue($cobrador->fresh()->esCobrador());

        Sanctum::actingAs($cobrador->fresh());
        $this->getJson('/api/user')->assertJsonPath('es_tecnico', false)->assertJsonPath('es_cobrador', true);
        $this->getJson('/api/tecnico/ruta')->assertForbidden();

        Sanctum::actingAs($this->admin);
        $fila = collect($this->getJson('/api/usuarios?per_page=50')->assertOk()->json('data'))->firstWhere('id', $cobrador->id);
        $this->assertEqualsCanonicalizing(['Personal', 'Persona'], array_column($fila['vinculado_a'], 'tipo'));

        // El tipo de persona TECNICO ya no existe.
        $this->assertArrayNotHasKey('TECNICO', config('sofia.tipos_persona'));
    }

    public function test_productos_del_catalogo_se_administran_y_salen_en_el_portal(): void
    {
        $id = $this->postJson('/api/productos-catalogo', [
            'codigo' => 'ASC-P8', 'categoria' => 'Ascensores de pasajeros', 'nombre' => 'Gen2 8 personas', 'orden' => 1,
            'especificaciones_texto' => "Capacidad: 8 personas\nVelocidad: 1 m/s",
        ])->assertCreated()->assertJsonPath('data.especificaciones.1.valor', '1 m/s')->json('data.id');

        $this->putJson("/api/productos-catalogo/{$id}", ['codigo' => 'ASC-P8', 'categoria' => 'Ascensores de pasajeros', 'nombre' => 'Gen2 Comfort'])->assertOk();

        $empresa = Empresa::create(['denominacion' => 'CLIENTE', 'nit' => '1', 'tipo_empresa' => 'CLIENTE']);
        $cliente = $this->conRol('Cliente', ['empresa_id' => $empresa->id]);
        $this->assertNotNull($cliente);
        $nombres = collect($this->getJson('/api/portal/catalogo')->assertOk()->json('data'))->flatten()->filter(fn ($v) => $v === 'Gen2 Comfort');
        $this->assertCount(1, $nombres);
        $this->postJson('/api/productos-catalogo', [])->assertForbidden(); // el cliente no administra el catálogo
    }

    public function test_el_cliente_ve_la_razon_social_como_titular_y_el_tipo_de_edificio_legible(): void
    {
        config(['sofia.pagos.cuenta_destino' => '111', 'sofia.pagos.titular' => 'Compañía Comercial General Industrial Limitada', 'sofia.pagos.titular_interno' => 'Persona de pruebas']);
        $empresa = Empresa::create(['denominacion' => 'CLIENTE', 'nit' => '1', 'tipo_empresa' => 'CLIENTE']);
        $edificio = Edificio::create(['codigo_edificio' => 'E-1', 'denominacion' => 'TORRE', 'tipo_edificacion' => 'EDIFICIO_MIXTO', 'empresa_id' => $empresa->id]);
        $this->contratoAprobado(['codigo_contrato' => 'C-1', 'empresa_id' => $empresa->id, 'edificio_id' => $edificio->id, 'fecha_inicio' => today()->subMonth()->toDateString(), 'fecha_fin' => today()->addYear()->toDateString(), 'monto_total' => 100]);
        $this->conRol('Cliente', ['empresa_id' => $empresa->id]);

        $cuenta = $this->getJson('/api/portal/pagos/cuenta')->assertOk()->json('data');
        $this->assertSame('Compañía Comercial General Industrial Limitada', $cuenta['titular']);
        $this->assertArrayNotHasKey('titular_interno', $cuenta);

        $this->assertStringStartsWith('Edificio mixto', $this->getJson('/api/portal/equipos')->json('data.0.tipo'));
    }

    public function test_avisos_de_citas_para_el_admin_siguen_funcionando(): void
    {
        $this->getJson('/api/citas/notificaciones')->assertOk();
        $this->assertSame(0, Cita::count());
        $this->assertSame(0, Contrato::count());
    }
}
