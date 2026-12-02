<?php

namespace Tests\Feature\Revision;

use App\Models\Cargo;
use App\Models\Contrato;
use App\Models\CuotaContrato;
use App\Models\Edificio;
use App\Models\Emergencia;
use App\Models\Empresa;
use App\Models\Equipo;
use App\Models\Persona;
use App\Models\Personal;
use App\Models\Profesion;
use App\Models\User;
use App\Models\VisitaMantenimiento;
use App\Services\AtrasosCriticosService;
use Database\Seeders\PermisosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Revisión integral – Fase 7: rol Técnico y seguridad (obs. 42–48) y los tests mínimos de seguridad. */
class Fase7TecnicoSeguridadTest extends TestCase
{
    use RefreshDatabase;

    private const FIRMA = ['ancho' => 300, 'alto' => 120, 'trazos' => [[[10, 10], [60, 40], [120, 30]]]];

    private Personal $rosa;

    private Personal $jorge;

    private Contrato $contrato;

    private Equipo $equipo;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['sofia.permisos_activos' => true]);
        User::create(['name' => 'Admin', 'username' => 'admin', 'email' => 'admin@otis.com', 'password' => 'secret123']);
        $this->seed(PermisosSeeder::class);

        $cargo = Cargo::create(['nombre' => 'TECNICO']);
        $profesion = Profesion::create(['nombre' => 'ELECTROMECANICO']);
        $this->rosa = Personal::create(['ci' => 'T1', 'nombres' => 'Rosa', 'apellidos' => 'Apaza', 'cargo_id' => $cargo->id, 'profesion_id' => $profesion->id]);
        $this->jorge = Personal::create(['ci' => 'T2', 'nombres' => 'Jorge', 'apellidos' => 'Choque', 'cargo_id' => $cargo->id, 'profesion_id' => $profesion->id]);

        $empresa = Empresa::create(['denominacion' => 'CLIENTE A', 'nit' => '1', 'tipo_empresa' => 'CLIENTE']);
        $edificio = Edificio::create(['codigo_edificio' => 'E-1', 'denominacion' => 'TORRE A', 'tipo_edificacion' => 'EDIFICIO_MIXTO', 'empresa_id' => $empresa->id]);
        $this->equipo = Equipo::create(['codigo' => 'E-1-ASC-1', 'descripcion' => 'Ascensor A', 'edificio_id' => $edificio->id]);
        Equipo::create(['codigo' => 'E-1-ASC-9', 'descripcion' => 'Fuera del contrato', 'edificio_id' => $edificio->id]);
        $this->contrato = $this->contratoAprobado(['codigo_contrato' => 'C-1', 'empresa_id' => $empresa->id, 'edificio_id' => $edificio->id, 'fecha_inicio' => today()->subMonth()->toDateString(), 'fecha_fin' => today()->addYear()->toDateString(), 'monto_total' => 1200]);
        $this->contrato->equipos()->attach($this->equipo);
    }

    private function usuario(string $rol, ?Personal $p = null, array $extra = []): User
    {
        $u = User::factory()->create(['personal_id' => $p?->id] + $extra);
        $u->assignRole($rol);
        Sanctum::actingAs($u);

        return $u;
    }

    private function visita(Personal $tecnico, array $datos = []): VisitaMantenimiento
    {
        $v = VisitaMantenimiento::create(collect($datos)->except('adelantada_por_riesgo')->all() + ['contrato_id' => $this->contrato->id, 'tipo' => 'PREVENTIVO', 'situacion' => 'PROGRAMADA', 'fecha_programada' => today()->toDateString(), 'nro_visita' => 1, 'tecnico_id' => $tecnico->id]);

        return isset($datos['adelantada_por_riesgo']) ? tap($v->forceFill(['adelantada_por_riesgo' => $datos['adelantada_por_riesgo']]))->saveQuietly() : $v;
    }

    private function emergencia(?Personal $tecnico, string $prioridad = 'P1', array $datos = []): Emergencia
    {
        $e = Emergencia::create(['equipo_id' => $this->equipo->id, 'gravedad' => 'Crítica', 'descripcion_fallo' => 'Personas atrapadas en cabina', 'situacion' => 'Reportado']);
        $e->forceFill($datos + ['tecnico_id' => $tecnico?->id, 'prioridad' => $prioridad, 'objetivo_horas' => $prioridad === 'P1' ? 2 : 4])->save();

        return $e;
    }

    // ------------------------------------------------------------------ obs. 42–43 y tests mínimos

    public function test_el_tecnico_de_campo_recibe_403_en_planillas_cobranzas_y_contratos_y_solo_ve_lo_suyo(): void
    {
        $mia = $this->visita($this->rosa);
        $ajena = $this->visita($this->jorge);
        $this->emergencia($this->rosa);
        $otra = $this->emergencia($this->jorge);
        $this->usuario(PermisosSeeder::TECNICO_CAMPO, $this->rosa);

        foreach (['/api/planillas', '/api/cobranzas', '/api/contratos', '/api/personal', '/api/reportes/cobranzas?agrupar_por=cliente'] as $ruta) {
            $this->getJson($ruta)->assertForbidden();
        }
        $this->postJson("/api/emergencias/{$otra->id}/asignar", ['tecnico_id' => $this->rosa->id])->assertForbidden();
        $this->putJson("/api/visitas-mantenimiento/{$mia->id}", ['situacion' => 'CANCELADA'])->assertForbidden();

        // Sus visitas y emergencias, nunca las de otro (ni por id ni en las estadísticas).
        $this->assertSame([$mia->id], collect($this->getJson('/api/visitas-mantenimiento')->assertOk()->json('data'))->pluck('id')->all());
        $this->getJson("/api/visitas-mantenimiento/{$ajena->id}")->assertNotFound();
        $this->getJson("/api/visitas-mantenimiento/{$ajena->id}/informe")->assertNotFound();
        $this->assertSame(1, $this->getJson('/api/visitas-mantenimiento/estadisticas')->json('data.total'));
        $this->assertCount(1, $this->getJson('/api/emergencias')->json('data'));
        $this->getJson("/api/emergencias/{$otra->id}")->assertNotFound();

        // El despacho, el cronograma de todos y los reportes generales no son suyos.
        $this->getJson('/api/emergencias/bandeja')->assertForbidden();
        $this->getJson('/api/visitas-mantenimiento/tablero')->assertForbidden();
        $this->getJson('/api/reportes/combinados/visitas_mantenimiento')->assertForbidden();
        $this->assertSame([], $this->getJson('/api/reportes/combinados')->json('data'));
        $this->assertArrayNotHasKey('visitas', $this->getJson('/api/dashboard/resumen')->json('data'));

        // Los equipos, en lectura.
        $this->getJson('/api/equipos')->assertOk();
        $this->postJson('/api/equipos', [])->assertForbidden();
    }

    public function test_el_supervisor_opera_lo_tecnico_y_asigna_pero_no_ve_financiero_ni_rrhh(): void
    {
        $e = $this->emergencia(null, 'P2');
        $this->usuario(PermisosSeeder::TECNICO_SUPERVISOR);

        foreach (['/api/planillas', '/api/cobranzas', '/api/personal', '/api/pagos-clientes', '/api/cuotas-contrato'] as $ruta) {
            $this->getJson($ruta)->assertForbidden();
        }
        $this->postJson('/api/almacenes', [])->assertForbidden(); // almacenes solo en lectura
        $this->getJson('/api/insumos')->assertOk();
        $this->getJson('/api/emergencias/bandeja')->assertOk();
        $this->getJson('/api/visitas-mantenimiento/tablero')->assertOk();

        // Elige al técnico sin pasar por RRHH y asigna la emergencia.
        $tecnicos = collect($this->getJson('/api/visitas-mantenimiento/tecnicos')->assertOk()->json('data'))->pluck('id');
        $this->assertTrue($tecnicos->contains($this->rosa->id));
        $this->postJson("/api/emergencias/{$e->id}/asignar", ['tecnico_id' => $this->rosa->id])->assertOk();
        $this->assertSame($this->rosa->id, $e->fresh()->tecnico_id);
    }

    public function test_el_cliente_solo_ve_sus_datos(): void
    {
        $otraEmpresa = Empresa::create(['denominacion' => 'CLIENTE B', 'nit' => '2', 'tipo_empresa' => 'CLIENTE']);
        $edificioB = Edificio::create(['codigo_edificio' => 'E-2', 'denominacion' => 'TORRE B', 'tipo_edificacion' => 'EDIFICIO_MIXTO', 'empresa_id' => $otraEmpresa->id]);
        $contratoB = $this->contratoAprobado(['codigo_contrato' => 'C-B', 'empresa_id' => $otraEmpresa->id, 'edificio_id' => $edificioB->id, 'fecha_inicio' => today()->subMonth()->toDateString(), 'fecha_fin' => today()->addYear()->toDateString(), 'monto_total' => 500]);
        $visitaB = VisitaMantenimiento::create(['contrato_id' => $contratoB->id, 'tipo' => 'PREVENTIVO', 'situacion' => 'REALIZADA', 'fecha_programada' => today()->toDateString(), 'nro_visita' => 1]);

        $this->usuario('Cliente', null, ['empresa_id' => $this->contrato->empresa_id]);
        $this->assertSame(['C-1'], collect($this->getJson('/api/portal/contratos')->assertOk()->json('data'))->pluck('codigo')->all());
        $this->getJson("/api/portal/mantenimientos/{$visitaB->id}")->assertNotFound();
        foreach (['/api/contratos', '/api/empresas', '/api/cobranzas', '/api/reportes/cobranzas?agrupar_por=cliente', '/api/reportes/seguimiento?tipo=mora_regional', '/api/alertas?tipo=contratos'] as $ruta) {
            $this->getJson($ruta)->assertForbidden();
        }
    }

    public function test_el_cobrador_solo_cobra_cuotas_de_contratos_aprobados(): void
    {
        $persona = Persona::create(['tipo_documento' => 'CI', 'numero_documento' => 'COB-1', 'primer_apellido' => 'Rojas', 'nombres' => 'Ana', 'tipo_persona' => 'COBRADOR', 'telefono_celular' => '70000000', 'correo_personal' => 'c@example.com']);
        $this->contrato->edificio->forceFill(['cobrador_id' => $persona->id])->save();
        $empresa = Empresa::create(['denominacion' => 'SIN APROBAR', 'nit' => '3', 'tipo_empresa' => 'CLIENTE']);
        $edificio = Edificio::create(['codigo_edificio' => 'E-3', 'denominacion' => 'TORRE C', 'tipo_edificacion' => 'EDIFICIO_MIXTO', 'empresa_id' => $empresa->id, 'cobrador_id' => $persona->id]);
        $enRegistro = Contrato::create(['codigo_contrato' => 'C-REG', 'empresa_id' => $empresa->id, 'edificio_id' => $edificio->id, 'fecha_inicio' => today()->toDateString(), 'fecha_fin' => today()->addYear()->toDateString(), 'monto_total' => 100]);
        $cuotaReg = CuotaContrato::create(['contrato_id' => $enRegistro->id, 'nro_cuota' => 1, 'fecha_cuota' => today()->toDateString(), 'monto_bs' => 100, 'estado_cuota' => 'PENDIENTE']);
        $cuotaApr = CuotaContrato::create(['contrato_id' => $this->contrato->id, 'nro_cuota' => 99, 'fecha_cuota' => today()->toDateString(), 'monto_bs' => 100, 'estado_cuota' => 'PENDIENTE']);

        $this->usuario('Cobrador', null, ['persona_id' => $persona->id]);
        $cobro = fn (CuotaContrato $c) => $this->postJson('/api/cobrador/cobros', ['cuota_id' => $c->id, 'tipo_cobro' => 'MANTENIMIENTO', 'metodo_pago' => 'EFECTIVO', 'monto' => 100, 'fecha_cobro' => today()->toDateString()]);

        $this->assertContains($cobro($cuotaReg)->status(), [404, 422]);
        $cobro($cuotaApr)->assertCreated();
        // El edificio del contrato sin aprobar no es parada de cobro (queda «al día», sin nada que cobrar).
        $paradas = collect($this->getJson('/api/cobrador/ruta')->assertOk()->json('data.paradas'))->pluck('edificio');
        $this->assertNotContains('TORRE C', $paradas->all());
    }

    public function test_el_rol_tecnico_viejo_se_divide_por_cargo(): void
    {
        Role::where('name', PermisosSeeder::TECNICO_SUPERVISOR)->delete();
        Role::where('name', PermisosSeeder::TECNICO_CAMPO)->delete();
        Role::create(['name' => 'Técnico', 'guard_name' => 'web']);
        $supervisor = Personal::create(['ci' => 'S1', 'nombres' => 'Luis', 'apellidos' => 'Mamani', 'cargo_id' => Cargo::create(['nombre' => 'TECNICO SUPERVISOR'])->id, 'profesion_id' => $this->rosa->profesion_id]);
        $campo = User::factory()->create(['personal_id' => $this->rosa->id]);
        $jefe = User::factory()->create(['personal_id' => $supervisor->id]);
        $campo->assignRole('Técnico');
        $jefe->assignRole('Técnico');

        $this->seed(PermisosSeeder::class);

        $this->assertSame([PermisosSeeder::TECNICO_CAMPO], $campo->fresh()->getRoleNames()->all());
        $this->assertSame([PermisosSeeder::TECNICO_SUPERVISOR], $jefe->fresh()->getRoleNames()->all());
        $this->assertFalse(Role::where('name', 'Técnico')->exists());
    }

    // ------------------------------------------------------------------ obs. 44: emergencias en Mi ruta

    public function test_mi_ruta_trae_sus_emergencias_p1_primero_con_llegue_y_cerrar(): void
    {
        $p3 = $this->emergencia($this->rosa, 'P3');
        $visitaP1 = $this->visita($this->rosa, ['tipo' => 'CORRECTIVO', 'equipo_id' => $this->equipo->id, 'nro_visita' => null]);
        $p1 = $this->emergencia($this->rosa, 'P1', ['visita_id' => $visitaP1->id]);
        $this->emergencia($this->jorge, 'P1');
        $this->usuario(PermisosSeeder::TECNICO_CAMPO, $this->rosa);

        $lista = $this->getJson('/api/tecnico/emergencias')->assertOk()->json('data');
        $this->assertSame([$p1->id, $p3->id], array_column($lista, 'id'));

        $this->postJson("/api/tecnico/emergencias/{$p1->id}/llegue")->assertOk();
        $this->assertSame(['En Proceso', 'EN_CURSO'], [$p1->fresh()->situacion, $visitaP1->fresh()->situacion]);
        $this->assertNotNull($p1->fresh()->fecha_llegada);

        // Con visita: se cierra con el informe de la visita (y la emergencia queda solucionada).
        $this->postJson("/api/tecnico/emergencias/{$p1->id}/cerrar", ['informe' => 'Se liberó a las personas y se cambió el contactor'])->assertUnprocessable();
        $this->postJson("/api/tecnico/visitas/{$visitaP1->id}/completar", ['informe' => 'Se liberó a las personas y se cambió el contactor'])->assertOk();
        $this->assertSame('Solucionado', $p1->fresh()->situacion);

        // Sin visita: se cierra con su propio informe.
        $this->postJson("/api/tecnico/emergencias/{$p3->id}/cerrar", ['informe' => 'Botón de planta baja reemplazado'])->assertOk();
        $this->assertSame(['Solucionado', 'Botón de planta baja reemplazado'], [$p3->fresh()->situacion, $p3->fresh()->informe_cierre]);
        $this->assertNotNull($p3->fresh()->fecha_solucion);
    }

    // ------------------------------------------------------------------ obs. 46–47: equipos, checklist, foto y firma

    public function test_la_visita_muestra_solo_los_equipos_del_contrato_y_exige_el_checklist(): void
    {
        Storage::fake();
        $visita = $this->visita($this->rosa);
        $this->usuario(PermisosSeeder::TECNICO_CAMPO, $this->rosa);

        $ruta = collect($this->getJson('/api/tecnico/ruta')->json('data'))->firstWhere('id', $visita->id);
        $this->assertSame(['E-1-ASC-1'], array_column($ruta['equipos'], 'codigo'));

        $informe = ['informe' => 'Mantenimiento preventivo completo sin novedades'];
        $this->postJson("/api/tecnico/visitas/{$visita->id}/completar", $informe)->assertUnprocessable()->assertJsonValidationErrors('checklist');

        $completo = array_fill_keys(array_keys(config('sofia.checklist_visita.puntos')), 'OK');
        $ajeno = Equipo::where('codigo', 'E-1-ASC-9')->value('id');
        $this->postJson("/api/tecnico/visitas/{$visita->id}/completar", $informe + ['checklist' => [$ajeno => $completo]])->assertUnprocessable();

        $completo['FRENOS'] = 'CORREGIDO';
        $this->postJson("/api/tecnico/visitas/{$visita->id}/completar", $informe + [
            'checklist' => [$this->equipo->id => $completo], 'firma' => self::FIRMA, 'firmado_por' => 'Rocío Mamani',
        ])->assertOk();
        $visita->refresh();
        $this->assertSame('CORREGIDO', $visita->checklist[$this->equipo->id]['FRENOS']);
        $this->assertSame('Rocío Mamani', $visita->firmado_por);
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $visita->firma_cliente);

        // Foto opcional, el mismo día; la oficina la puede ver.
        $this->post("/api/tecnico/visitas/{$visita->id}/foto", ['foto' => UploadedFile::fake()->create('trabajo.jpg', 200, 'image/jpeg')], ['Accept' => 'application/json'])->assertOk();
        $this->assertNotNull($visita->fresh()->foto_path);
        $this->usuario(PermisosSeeder::TECNICO_SUPERVISOR);
        $this->get("/api/visitas-mantenimiento/{$visita->id}/foto")->assertOk();
    }

    // ------------------------------------------------------------------ obs. 48: atrasos críticos

    public function test_avisa_una_vez_las_p1_p2_vencidas_y_las_visitas_adelantadas_atrasadas(): void
    {
        $vencida = $this->emergencia($this->rosa, 'P2');
        $vencida->forceFill(['created_at' => now()->subHours(5)])->saveQuietly(); // objetivo 4 h
        $this->emergencia($this->rosa, 'P1'); // recién reportada: todavía en plazo
        $p3 = $this->emergencia(null, 'P3');
        $p3->forceFill(['created_at' => now()->subDays(3)])->saveQuietly(); // P3 no es crítica
        $this->visita($this->rosa, ['fecha_programada' => today()->subDays(2)->toDateString(), 'adelantada_por_riesgo' => true]);
        $this->visita($this->jorge, ['fecha_programada' => today()->subDays(2)->toDateString()]); // atrasada, pero no adelantada

        $servicio = app(AtrasosCriticosService::class);
        $pendientes = $servicio->pendientes();
        $this->assertSame([$vencida->id], array_column($pendientes['emergencias'], 'id'));
        $this->assertCount(1, $pendientes['visitas']);

        $this->assertSame(2, $servicio->avisar());
        $this->assertSame(0, $servicio->avisar()); // una sola vez
        $this->assertNotNull($vencida->fresh()->alerta_atraso_en);

        // Sigue en el panel mientras esté atrasado.
        Sanctum::actingAs(User::find(1));
        $r = $this->getJson('/api/dashboard/resumen')->json('data.atrasos_criticos');
        $this->assertCount(1, $r['emergencias']);
    }
}
