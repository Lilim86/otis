<?php

namespace Tests\Feature\Revision;

use App\Contracts\ClasificadorEmergencias;
use App\Models\Cargo;
use App\Models\Contrato;
use App\Models\Edificio;
use App\Models\Emergencia;
use App\Models\Empresa;
use App\Models\Equipo;
use App\Models\Personal;
use App\Models\Profesion;
use App\Models\User;
use App\Models\VisitaMantenimiento;
use App\Services\AlertaEmergenciasService;
use App\Services\CronogramaService;
use App\Services\EmergenciaService;
use App\Services\TableroTecnicosService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Revisión integral – Fase 3: un solo flujo de fallas (obs. 7–9, 11–13, 15, 16, 18). */
class Fase3FlujoFallasTest extends TestCase
{
    use RefreshDatabase;

    private Edificio $edificio;

    private Equipo $equipo;

    private Contrato $contrato;

    private Personal $tecnico;

    protected function setUp(): void
    {
        parent::setUp();
        config(['sofia.cargos_tecnicos' => ['TECNICO']]);
        Sanctum::actingAs(User::create(['name' => 'Secretaría', 'username' => 'sec', 'email' => 'sec@otis.com', 'password' => 'secret123']));
        $empresa = Empresa::create(['denominacion' => 'CLIENTE', 'nit' => '1', 'tipo_empresa' => 'CLIENTE']);
        $this->edificio = Edificio::create(['codigo_edificio' => 'E-1', 'denominacion' => 'HOTEL', 'tipo_edificacion' => 'HOTEL', 'empresa_id' => $empresa->id, 'latitud' => -16.50, 'longitud' => -68.13]);
        $this->equipo = Equipo::create(['codigo' => 'E-1-ASC-1', 'descripcion' => 'Ascensor 1', 'edificio_id' => $this->edificio->id]);
        $this->contrato = $this->contratoAprobado(['codigo_contrato' => 'C-1', 'empresa_id' => $empresa->id, 'edificio_id' => $this->edificio->id, 'fecha_inicio' => today()->subMonth()->toDateString(), 'fecha_fin' => today()->addYear()->toDateString(), 'monto_total' => 1200]);
        $this->contrato->equipos()->attach($this->equipo);
        $this->tecnico = Personal::create(['ci' => 'T1', 'nombres' => 'Rosa', 'apellidos' => 'Apaza', 'cargo_id' => Cargo::create(['nombre' => 'TECNICO'])->id, 'profesion_id' => Profesion::create(['nombre' => 'X'])->id]);
    }

    public function test_la_emergencia_crea_su_visita_correctiva_y_si_es_p1_se_asigna_sola(): void
    {
        $r = $this->postJson('/api/emergencias', ['equipo_id' => $this->equipo->id, 'descripcion_fallo' => 'Hay personas atrapadas entre pisos', 'personas_atrapadas' => true])
            ->assertCreated()->assertJsonPath('data.prioridad', 'P1')->assertJsonPath('data.objetivo_horas', 2);

        $e = Emergencia::find($r->json('data.id'));
        $visita = VisitaMantenimiento::find($e->visita_id);
        $this->assertSame(['CORRECTIVO', $this->equipo->id, 'P1', $this->contrato->id], [$visita->tipo, $visita->equipo_id, $visita->prioridad, $visita->contrato_id]);
        // Autoasignación: la emergencia y su visita quedan con el mismo técnico.
        $this->assertSame([$this->tecnico->id, $this->tecnico->id, 'En Proceso'], [$e->tecnico_id, $visita->tecnico_id, $e->situacion]);
        $this->assertTrue($visita->asignada_automaticamente);

        // Una P4 no se autoasigna.
        $leve = $this->postJson('/api/emergencias', ['equipo_id' => $this->equipo->id, 'descripcion_fallo' => 'El espejo de la cabina está rayado'])->assertCreated();
        $this->assertSame('P4', $leve->json('data.prioridad'));
        $this->assertNull(Emergencia::find($leve->json('data.id'))->tecnico_id);
    }

    public function test_sin_contrato_vigente_se_registra_sin_visita_y_la_bandeja_lo_marca(): void
    {
        $suelto = Equipo::create(['codigo' => 'SUELTO', 'descripcion' => 'Sin contrato', 'edificio_id' => Edificio::create(['codigo_edificio' => 'E-2', 'denominacion' => 'OTRO', 'tipo_edificacion' => 'HOTEL'])->id]);

        $r = $this->postJson('/api/emergencias', ['equipo_id' => $suelto->id, 'descripcion_fallo' => 'No funciona desde la mañana'])->assertCreated();
        $this->assertNull($r->json('data.visita_id'));
        $this->assertStringContainsString('contrato', $r->json('data.aviso'));

        $fila = collect($this->getJson('/api/emergencias/bandeja')->assertOk()->json('data'))->firstWhere('id', $r->json('data.id'));
        $this->assertTrue($fila['sin_contrato']);
    }

    public function test_cuando_la_visita_queda_realizada_la_emergencia_se_soluciona(): void
    {
        $id = $this->postJson('/api/emergencias', ['equipo_id' => $this->equipo->id, 'descripcion_fallo' => 'Ruido fuerte al subir'])->json('data.id');
        $e = Emergencia::find($id);

        VisitaMantenimiento::find($e->visita_id)->update(['situacion' => 'REALIZADA', 'fecha_realizada' => today()->toDateString()]);

        $e->refresh();
        $this->assertSame('Solucionado', $e->situacion);
        $this->assertNotNull($e->fecha_solucion);
    }

    public function test_la_bandeja_separa_esperando_de_en_atencion_y_alerta_a_la_mitad_del_tiempo(): void
    {
        Mail::fake();
        Carbon::setTestNow(now()->subHours(5));
        $sinTecnico = Emergencia::create(['equipo_id' => $this->equipo->id, 'gravedad' => 'Moderada', 'criticidad' => 'ALTA', 'descripcion_fallo' => 'Detenido', 'situacion' => 'Reportado']);
        $conTecnico = Emergencia::create(['equipo_id' => $this->equipo->id, 'gravedad' => 'Moderada', 'criticidad' => 'ALTA', 'descripcion_fallo' => 'Detenido 2', 'situacion' => 'Reportado']);
        $conTecnico->forceFill(['tecnico_id' => $this->tecnico->id, 'fecha_asignacion' => now()->addHour(), 'situacion' => 'En Proceso'])->save();
        Carbon::setTestNow();

        $filas = collect($this->getJson('/api/emergencias/bandeja')->assertOk()->json('data'))->keyBy('id');
        // P2 = 8 h: con 5 h sin técnico ya pasó la mitad.
        $this->assertSame(['P2', true, 300, null], [$filas[$sinTecnico->id]['prioridad'], $filas[$sinTecnico->id]['alerta'], $filas[$sinTecnico->id]['esperando_min'], $filas[$sinTecnico->id]['en_atencion_min']]);
        $this->assertSame([false, null, 240], [$filas[$conTecnico->id]['alerta'], $filas[$conTecnico->id]['esperando_min'], $filas[$conTecnico->id]['en_atencion_min']]);

        // El aviso al supervisor sale una sola vez.
        User::first()->forceFill(['estado' => true])->save();
        $this->assertSame(1, app(AlertaEmergenciasService::class)->avisar());
        $this->assertNotNull($sinTecnico->fresh()->alerta_supervisor_en);
        $this->assertSame(0, app(AlertaEmergenciasService::class)->avisar());
    }

    public function test_la_visita_correctiva_exige_un_equipo_del_contrato(): void
    {
        $base = ['contrato_id' => $this->contrato->id, 'tipo' => 'CORRECTIVO', 'fecha_programada' => today()->toDateString()];
        $this->postJson('/api/visitas-mantenimiento', $base)->assertStatus(422)->assertJsonValidationErrors('equipo_id');
        $ajeno = Equipo::create(['codigo' => 'AJENO', 'descripcion' => 'x', 'edificio_id' => $this->edificio->id]);
        $this->postJson('/api/visitas-mantenimiento', $base + ['equipo_id' => $ajeno->id])->assertStatus(422)->assertJsonValidationErrors('equipo_id');
        $this->postJson('/api/visitas-mantenimiento', $base + ['equipo_id' => $this->equipo->id])->assertCreated()->assertJsonPath('data.equipo.codigo', 'E-1-ASC-1');
        // La preventiva puede ir sin equipo.
        $this->postJson('/api/visitas-mantenimiento', ['contrato_id' => $this->contrato->id, 'fecha_programada' => today()->addDay()->toDateString()])->assertCreated();
    }

    public function test_el_cronograma_crea_una_preventiva_por_equipo_cubierto(): void
    {
        $this->contrato->equipos()->attach(Equipo::create(['codigo' => 'E-1-ASC-2', 'descripcion' => 'Ascensor 2', 'edificio_id' => $this->edificio->id]));
        $visitas = app(CronogramaService::class)->generar($this->contrato);

        $porFecha = $visitas->groupBy(fn ($v) => $v->fecha_programada->toDateString());
        $this->assertTrue($porFecha->every(fn ($g) => $g->pluck('equipo_id')->sort()->values()->count() === 2));
    }

    public function test_atrasadas_y_proximas_son_las_mismas_en_panel_cronograma_y_portal(): void
    {
        $crear = fn ($dias, $situacion = 'PROGRAMADA') => VisitaMantenimiento::create(['contrato_id' => $this->contrato->id, 'equipo_id' => $this->equipo->id, 'fecha_programada' => today()->addDays($dias)->toDateString(), 'situacion' => $situacion]);
        $crear(-6, 'REPROGRAMADA');
        $crear(-2);
        $crear(-1, 'REALIZADA');
        $proxima = $crear(3);
        $crear(10);

        $this->assertSame(2, VisitaMantenimiento::atrasadas()->count());
        // El panel mira solo la semana que viene y aun así ve las 2 atrasadas.
        $this->assertSame(2, app(TableroTecnicosService::class)->armar(today()->toDateString(), today()->addDays(7)->toDateString())['resumen']['atrasadas']);

        $lista = $this->getJson('/api/visitas-mantenimiento?vista=proximas')->assertOk()->json('data');
        $this->assertSame($proxima->id, $lista[0]['id']);
        $this->assertCount(2, $this->getJson('/api/visitas-mantenimiento?vista=atrasadas')->json('data'));
        // Sin filtro: la más nueva primero.
        $this->assertSame(today()->addDays(10)->toDateString(), $this->getJson('/api/visitas-mantenimiento')->json('data.0.fecha_programada'));

        $cliente = User::create(['name' => 'Cliente', 'username' => 'cli', 'email' => 'c@x.com', 'password' => 'secret123', 'empresa_id' => $this->contrato->empresa_id]);
        $this->seed(\Database\Seeders\PermisosSeeder::class);
        $cliente->assignRole('Cliente');
        Sanctum::actingAs($cliente);
        $r = $this->getJson('/api/portal/resumen')->assertOk();
        $this->assertSame([$proxima->id, 2], [$r->json('data.proxima_visita.id'), $r->json('data.visitas_atrasadas')]);
    }

    public function test_clasificador_unico_con_las_senales_nuevas_separadas(): void
    {
        $c = app(ClasificadorEmergencias::class);

        $quemado = $c->clasificar('Hay olor a quemado en la sala de máquinas', null);
        $this->assertSame(['P1', 'MOTOR_TRACCION'], [$quemado['prioridad'], $quemado['componente']]);
        $chirrido = $c->clasificar('Chirría al subir', null);
        $this->assertSame(['P3', 'CABLES_POLEAS'], [$chirrido['prioridad'], $chirrido['componente']]);
        // «personas atasc» ya incluye a «atasc»: no se repite.
        $this->assertSame(['personas atasc'], array_values(array_filter($c->clasificar('Hay personas atascadas', null)['senales'], fn ($s) => str_contains($s, 'atasc'))));

        // La prueba de Ingeniería usa el mismo clasificador y separa las señales.
        $this->postJson('/api/ingenieria/clasificar-falla', ['descripcion' => 'Personas atrapadas entre pisos'])->assertOk()
            ->assertJsonPath('data.prioridad', 'P1')->assertJsonPath('data.palabras', fn ($p) => in_array('entre pisos', $p, true) && in_array('atrapad', $p, true));
    }

    public function test_las_emergencias_viejas_reciben_su_visita_y_las_p1_se_asignan(): void
    {
        $vieja = Emergencia::create(['equipo_id' => $this->equipo->id, 'gravedad' => 'Crítica', 'criticidad' => 'CRITICA', 'descripcion_fallo' => 'Atrapados', 'situacion' => 'Reportado', 'personas_atrapadas' => true]);
        $resuelta = Emergencia::create(['equipo_id' => $this->equipo->id, 'gravedad' => 'Leve', 'criticidad' => 'BAJA', 'descripcion_fallo' => 'Luz', 'situacion' => 'Solucionado']);

        $r = app(EmergenciaService::class)->completarPendientes();

        $this->assertSame(['visitas' => 2, 'asignadas' => 1, 'sin_contrato' => 0], $r);
        $this->assertSame($this->tecnico->id, $vieja->fresh()->tecnico_id);
        $this->assertSame('REALIZADA', VisitaMantenimiento::find($resuelta->fresh()->visita_id)->situacion);
        $this->assertSame(['visitas' => 0, 'asignadas' => 0, 'sin_contrato' => 0], app(EmergenciaService::class)->completarPendientes());
    }
}
