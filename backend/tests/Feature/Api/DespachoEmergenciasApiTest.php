<?php

namespace Tests\Feature\Api;

use App\Contracts\ClasificadorEmergencias;
use App\Mail\EmergenciaAsignadaMail;
use App\Models\Edificio;
use App\Models\Equipo;
use App\Models\Cargo;
use App\Models\Departamento;
use App\Models\Emergencia;
use App\Models\Municipio;
use App\Models\OrdenMantenimiento;
use App\Models\Pais;
use App\Models\Personal;
use App\Models\Profesion;
use App\Models\Provincia;
use App\Models\Insumo;
use App\Models\User;
use App\Models\Zona;
use App\Services\Clasificador\ClasificadorHttp;
use App\Services\Clasificador\ClasificadorPorReglas;
use App\Services\DespachoService;
use Database\Seeders\PermisosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DespachoEmergenciasApiTest extends TestCase
{
    use RefreshDatabase;

    private Zona $sopocachi;

    private Zona $calacoto;

    private Equipo $equipo;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-22 10:00:00');
        Sanctum::actingAs(User::create(['name' => 'Admin', 'username' => 'admin', 'email' => 'admin@otis.com', 'password' => 'secret123']));

        $pais = Pais::create(['nombre' => 'BOLIVIA', 'codigo_iso' => 'BO']);
        $depto = Departamento::create(['nombre' => 'LA PAZ', 'pais_id' => $pais->id]);
        $municipio = Municipio::create(['nombre' => 'LA PAZ', 'provincia_id' => Provincia::create(['nombre' => 'MURILLO', 'departamento_id' => $depto->id])->id]);
        $this->sopocachi = Zona::create(['nombre' => 'SOPOCACHI', 'municipio_id' => $municipio->id]);
        $this->calacoto = Zona::create(['nombre' => 'CALACOTO', 'municipio_id' => $municipio->id]);
        $edificio = Edificio::create(['codigo_edificio' => 'ING-02', 'denominacion' => 'TORRE GIRASOLES', 'tipo_edificacion' => 'EDIFICIO_DEPARTAMENTOS', 'zona_id' => $this->sopocachi->id]);
        $this->equipo = Equipo::create(['codigo' => 'ASC-001', 'descripcion' => 'Ascensor de pasajeros', 'edificio_id' => $edificio->id, 'marca' => 'OTIS', 'modelo' => 'Gen2']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function tecnico(string $nombre, ?Zona $zona, bool $disponible = true, string $cargo = 'TECNICO'): Personal
    {
        return Personal::create([
            'cargo_id' => Cargo::firstOrCreate(['nombre' => $cargo])->id, 'profesion_id' => Profesion::firstOrCreate(['nombre' => 'ELECTROMECANICO'])->id,
            'ci' => (string) random_int(100000, 999999), 'nombres' => $nombre, 'apellidos' => 'Prueba',
            'zona_base_id' => $zona?->id, 'disponible' => $disponible,
        ]);
    }

    private function emergencia(array $datos = []): Emergencia
    {
        $e = new Emergencia($datos + ['equipo_id' => $this->equipo->id, 'descripcion_fallo' => 'Falla', 'gravedad' => 'Moderada', 'situacion' => 'Reportado']);
        $e->forceFill(array_intersect_key($datos, array_flip(['criticidad_sugerida', 'componente_sugerido', 'insumo_sugerido_id', 'tecnico_id', 'fecha_asignacion', 'fecha_solucion'])))->save();

        return $e;
    }

    // ------------------------------------------------------------------ clasificador por reglas

    public function test_personas_atrapadas_siempre_es_critica(): void
    {
        $reglas = app(ClasificadorPorReglas::class);

        // Aunque el texto hable de algo menor, si hay gente adentro es crítico.
        $this->assertSame('CRITICA', $reglas->clasificar('La luz de la cabina parpadea', $this->equipo, true)['criticidad']);
        $this->assertSame('CRITICA', $reglas->clasificar('Hay dos personas ATRAPADAS entre pisos', $this->equipo)['criticidad']);
        $this->assertSame('CRITICA', $reglas->clasificar('Ascensor detenido con gente adentro', null)['criticidad']);
    }

    public function test_ruido_en_puerta_es_media_y_componente_puertas(): void
    {
        $s = app(ClasificadorPorReglas::class)->clasificar('Hace ruido en la puerta al cerrar', $this->equipo);

        $this->assertSame(['MEDIA', 'PUERTAS', 'REGLAS'], [$s['criticidad'], $s['componente'], $s['origen']]);
        $this->assertGreaterThan(55, $s['confianza']);
    }

    /** Clasificador único: la criticidad es la prioridad del triage (P1 = CRITICA … P4 = BAJA). */
    public function test_normaliza_tildes_y_sin_coincidencias_es_baja_con_poca_confianza(): void
    {
        $reglas = app(ClasificadorPorReglas::class);

        $s = $reglas->clasificar('El BOTÓN del piso 5 no responde', null);
        $this->assertSame(['ALTA', 'BOTONERA_SENALIZACION'], [$s['criticidad'], $s['componente']]);
        // Detenido y con el freno trabado es riesgo físico: P1.
        $this->assertSame(['CRITICA', 'FRENOS'], array_values(array_intersect_key($reglas->clasificar('Está parado, el freno no suelta', null), array_flip(['criticidad', 'componente']))));
        // Palabras ambiguas que no deben confundir: una luz apagada es menor y "llamadas" no es la botonera.
        $this->assertSame(['BAJA', 'BOTONERA_SENALIZACION'], array_values(array_intersect_key($reglas->clasificar('La luz de la botonera no enciende', null), array_flip(['criticidad', 'componente']))));
        $this->assertSame(['ALTA', 'OTRO'], array_values(array_intersect_key($reglas->clasificar('No funciona, no responde a las llamadas', null), array_flip(['criticidad', 'componente']))));
        $this->assertSame(['BAJA', 'OTRO', 30.0], array_values(array_intersect_key($reglas->clasificar('Algo raro pasa', null), array_flip(['criticidad', 'componente', 'confianza']))));
        // Señales nuevas: «atascó» con gente adentro y el componente ya no es «Otro».
        $atasco = $reglas->clasificar('Se atascó el ascensor, hay personas atascadas', null);
        $this->assertSame(['P1', 'PUERTAS'], [$atasco['prioridad'], $atasco['componente']]);
    }

    public function test_el_repuesto_sugerido_es_el_mas_usado_en_ese_componente(): void
    {
        $rodillo = Insumo::create(['codigo' => 'REP-1', 'descripcion' => 'Rodillo de puerta', 'tipo' => 'REPUESTO']);
        $sensor = Insumo::create(['codigo' => 'REP-2', 'descripcion' => 'Sensor de puerta', 'tipo' => 'REPUESTO']);
        $freno = Insumo::create(['codigo' => 'REP-3', 'descripcion' => 'Zapata de freno', 'tipo' => 'REPUESTO']);
        $puerta = $this->emergencia(['componente_sugerido' => 'PUERTAS']);
        $frenos = $this->emergencia(['componente_sugerido' => 'FRENOS']);
        foreach ([[$puerta, $rodillo, 3], [$puerta, $sensor, 1], [$puerta, $rodillo, 2], [$frenos, $freno, 9]] as $n => [$e, $r, $c]) {
            OrdenMantenimiento::create(['codigo_orden' => "OM-{$n}", 'equipo_id' => $this->equipo->id, 'equipo_ascensor' => 'ASC-001', 'fecha_programada' => '2026-11-01', 'descripcion_trabajo' => 'x', 'insumo_id' => $r->id, 'cantidad_utilizada' => $c, 'emergencia_id' => $e->id]);
        }

        $s = app(ClasificadorPorReglas::class)->clasificar('La puerta no cierra', $this->equipo);
        $this->assertSame($rodillo->id, $s['repuesto_id']);
        $this->assertNull(app(ClasificadorPorReglas::class)->clasificar('Algo raro', null)['repuesto_id']);
    }

    public function test_el_clasificador_http_usa_las_reglas_si_el_modelo_falla(): void
    {
        config(['despacho.modelo.url' => 'https://modelo.invalid/clasificar']);
        // Primera llamada: el servicio cae. Segunda: responde bien.
        Http::fakeSequence()->push('caído', 500)->push(['criticidad' => 'ALTA', 'componente' => 'MOTOR_TRACCION', 'confianza' => 88.4]);

        $s = app(ClasificadorHttp::class)->clasificar('ruido en la puerta', null);
        $this->assertSame(['MEDIA', 'PUERTAS', 'REGLAS'], [$s['criticidad'], $s['componente'], $s['origen']]);

        $this->assertSame(['ALTA', 'MOTOR_TRACCION', 88.4, 'MODELO'], array_values(array_intersect_key(app(ClasificadorHttp::class)->clasificar('x', null), array_flip(['criticidad', 'componente', 'confianza', 'origen']))));

        // Por defecto el sistema usa las reglas.
        $this->assertInstanceOf(ClasificadorPorReglas::class, app(ClasificadorEmergencias::class));
    }

    // ------------------------------------------------------------------ registro y bandeja

    public function test_al_crear_se_clasifica_y_la_persona_puede_corregir(): void
    {
        $r = $this->postJson('/api/emergencias', ['equipo_id' => $this->equipo->id, 'descripcion_fallo' => 'Hay personas atrapadas, la puerta no abre'])->assertCreated();
        $r->assertJsonPath('data.criticidad', 'CRITICA')->assertJsonPath('data.criticidad_sugerida', 'CRITICA')
            ->assertJsonPath('data.componente_sugerido', 'PUERTAS')->assertJsonPath('data.origen_sugerencia', 'REGLAS')
            ->assertJsonPath('data.gravedad', 'Crítica')->assertJsonPath('data.situacion', 'Reportado');

        // Si la persona elige otra criticidad, se respeta (la sugerencia queda guardada para medir el acierto).
        $id = $this->postJson('/api/emergencias', ['equipo_id' => $this->equipo->id, 'descripcion_fallo' => 'Ruido fuerte al subir', 'criticidad' => 'ALTA'])
            ->assertCreated()->assertJsonPath('data.criticidad', 'ALTA')->assertJsonPath('data.criticidad_sugerida', 'MEDIA')->json('data.id');

        $this->putJson("/api/emergencias/{$id}", ['equipo_id' => $this->equipo->id, 'descripcion_fallo' => 'Ruido fuerte al subir', 'criticidad' => 'BAJA'])
            ->assertOk()->assertJsonPath('data.criticidad', 'BAJA')->assertJsonPath('data.gravedad', 'Leve');
        $this->postJson('/api/emergencias', ['equipo_id' => $this->equipo->id, 'descripcion_fallo' => 'x', 'criticidad' => 'URGENTISIMA'])->assertJsonValidationErrors('criticidad');
    }

    public function test_solucionar_guarda_la_hora_de_solucion(): void
    {
        $id = $this->postJson('/api/emergencias', ['equipo_id' => $this->equipo->id, 'descripcion_fallo' => 'Detenido en el piso 3'])->json('data.id');
        Carbon::setTestNow('2026-11-22 11:30:00');

        $this->putJson("/api/emergencias/{$id}", ['equipo_id' => $this->equipo->id, 'descripcion_fallo' => 'Detenido en el piso 3', 'situacion' => 'Solucionado'])->assertOk();

        $this->assertSame('2026-11-22 11:30:00', Emergencia::find($id)->fecha_solucion->toDateTimeString());
    }

    public function test_la_bandeja_ordena_por_criticidad_y_antiguedad(): void
    {
        $crear = function (string $criticidad, string $hora, string $situacion = 'Reportado') {
            Carbon::setTestNow("2026-11-22 {$hora}");

            return $this->emergencia(['criticidad' => $criticidad, 'situacion' => $situacion, 'descripcion_fallo' => "{$criticidad} {$hora}"])->id;
        };
        $media = $crear('MEDIA', '07:00:00');
        $criticaNueva = $crear('CRITICA', '09:00:00');
        $baja = $crear('BAJA', '06:00:00');
        $alta = $crear('ALTA', '08:30:00', 'En Proceso');
        $criticaVieja = $crear('CRITICA', '08:00:00');
        $crear('CRITICA', '05:00:00', 'Solucionado');
        Carbon::setTestNow('2026-11-22 10:00:00');

        $r = $this->getJson('/api/emergencias/bandeja')->assertOk();

        $this->assertSame([$criticaVieja, $criticaNueva, $alta, $media, $baja], array_column($r->json('data'), 'id'));
        $r->assertJsonPath('data.0.minutos', 120)->assertJsonPath('data.0.peso', 4)->assertJsonPath('data.0.zona', 'SOPOCACHI');
    }

    // ------------------------------------------------------------------ candidatos y asignación

    public function test_los_candidatos_priorizan_zona_disponibilidad_y_carga(): void
    {
        $lejos = $this->tecnico('Lejos', $this->calacoto);
        $ocupado = $this->tecnico('Ocupado', $this->sopocachi);
        $libre = $this->tecnico('Libre', $this->sopocachi);
        $noDisponible = $this->tecnico('Descansa', $this->sopocachi, false);
        $this->tecnico('Contadora', $this->sopocachi, true, 'CONTADOR'); // no es técnico
        $this->emergencia(['tecnico_id' => $ocupado->id, 'situacion' => 'En Proceso']);
        $this->emergencia(['tecnico_id' => $libre->id, 'situacion' => 'Solucionado']); // cerrada: no cuenta

        $e = $this->emergencia(['criticidad' => 'ALTA']);
        $c = $this->getJson("/api/emergencias/{$e->id}/candidatos")->assertOk()->json('data');

        $this->assertSame([$libre->id, $ocupado->id, $noDisponible->id], array_column($c, 'id'));
        $this->assertStringContainsString('Misma zona del equipo (SOPOCACHI)', $c[0]['motivo']);
        $this->assertStringContainsString('sin emergencias abiertas', $c[0]['motivo']);
        $this->assertStringContainsString('1 emergencia(s) abierta(s)', $c[1]['motivo']);
        $this->assertStringContainsString('no disponible', $c[2]['motivo']);
        $this->assertNotContains($lejos->id, array_column($c, 'id'));
    }

    public function test_el_motivo_avisa_si_hay_stock_del_repuesto_sugerido(): void
    {
        $this->tecnico('Ana', $this->sopocachi);
        $sin = Insumo::create(['codigo' => 'REP-9', 'descripcion' => 'Placa Gen2', 'tipo' => 'REPUESTO', 'stock_actual' => 0]);
        $e = $this->emergencia(['insumo_sugerido_id' => $sin->id]);

        $this->assertStringContainsString('sin stock de Placa Gen2', app(DespachoService::class)->sugerirTecnico($e)[0]['motivo']);
    }

    public function test_asignar_registra_tecnico_hora_y_avisa_por_correo(): void
    {
        Mail::fake();
        $tecnico = $this->tecnico('Carlos', $this->sopocachi);
        User::factory()->create(['personal_id' => $tecnico->id, 'email' => 'carlos@otis.test']);
        $e = $this->emergencia(['criticidad' => 'CRITICA', 'personas_atrapadas' => true]);
        Carbon::setTestNow('2026-11-22 10:07:00');

        $this->postJson("/api/emergencias/{$e->id}/asignar", ['tecnico_id' => $tecnico->id])->assertOk()
            ->assertJsonPath('data.situacion', 'En Proceso')->assertJsonPath('data.tecnico.id', $tecnico->id);

        $e->refresh();
        $this->assertSame([$tecnico->id, '2026-11-22 10:07:00'], [$e->tecnico_id, $e->fecha_asignacion->toDateTimeString()]);
        Mail::assertSent(EmergenciaAsignadaMail::class, fn ($m) => $m->hasTo('carlos@otis.test') && in_array('HAY PERSONAS ATRAPADAS: ve de inmediato.', $m->lineas, true));
    }

    public function test_asignar_valida_tecnico_y_no_deja_nada_a_medias(): void
    {
        Mail::fake();
        $contadora = $this->tecnico('Contadora', $this->sopocachi, true, 'CONTADOR');
        $e = $this->emergencia();

        $this->postJson("/api/emergencias/{$e->id}/asignar", ['tecnico_id' => $contadora->id])->assertJsonValidationErrors('tecnico_id');
        $this->postJson("/api/emergencias/{$e->id}/asignar", [])->assertJsonValidationErrors('tecnico_id');
        $this->assertSame([null, null, 'Reportado'], [$e->fresh()->tecnico_id, $e->fresh()->fecha_asignacion, $e->fresh()->situacion]);

        $cerrada = $this->emergencia(['situacion' => 'Solucionado']);
        $this->postJson("/api/emergencias/{$cerrada->id}/asignar", ['tecnico_id' => $this->tecnico('Ana', null)->id])->assertStatus(409);
        Mail::assertNothingSent();
    }

    public function test_permisos_del_despacho(): void
    {
        config(['sofia.permisos_activos' => true]);
        $this->seed(PermisosSeeder::class);
        $tecnico = $this->tecnico('Ana', $this->sopocachi);
        $e = $this->emergencia();

        $secretaria = User::factory()->create();
        $secretaria->assignRole('Secretaría');
        Sanctum::actingAs($secretaria);
        $this->getJson('/api/emergencias/bandeja')->assertOk();
        $this->getJson("/api/emergencias/{$e->id}/candidatos")->assertOk();
        $this->postJson("/api/emergencias/{$e->id}/asignar", ['tecnico_id' => $tecnico->id])->assertOk();

        $cobrador = User::factory()->create();
        $cobrador->assignRole('Cobrador');
        Sanctum::actingAs($cobrador);
        $this->getJson('/api/emergencias/bandeja')->assertForbidden()->assertJsonPath('message', 'No tienes permiso para esta operación (emergencias.ver).');
        $this->postJson("/api/emergencias/{$e->id}/asignar", ['tecnico_id' => $tecnico->id])->assertForbidden()->assertJsonPath('message', 'No tienes permiso para esta operación (emergencias.asignar).');
    }

    public function test_la_orden_de_mantenimiento_puede_venir_de_una_emergencia(): void
    {
        $e = $this->emergencia();
        $base = ['codigo_orden' => 'OM-1', 'equipo_id' => $this->equipo->id, 'fecha_programada' => '2026-11-22', 'descripcion_trabajo' => 'Cambio de rodillo'];

        $this->postJson('/api/ordenes-mantenimiento', $base + ['emergencia_id' => $e->id])->assertCreated()->assertJsonPath('data.emergencia.id', $e->id);
        $this->postJson('/api/ordenes-mantenimiento', ['codigo_orden' => 'OM-2'] + $base + ['emergencia_id' => 999])->assertJsonValidationErrors('emergencia_id');
        $this->postJson('/api/ordenes-mantenimiento', ['codigo_orden' => 'OM-3'] + $base)->assertCreated();
    }

    // ------------------------------------------------------------------ indicadores

    public function test_reporte_de_atencion_de_emergencias(): void
    {
        // Dos críticas (una acertada, asignada a los 10 min y resuelta a los 60) y una media mal sugerida.
        Carbon::setTestNow('2026-11-20 08:00:00');
        $this->emergencia(['criticidad' => 'CRITICA', 'criticidad_sugerida' => 'CRITICA', 'fecha_asignacion' => '2026-11-20 08:10:00', 'fecha_solucion' => '2026-11-20 09:00:00', 'situacion' => 'Solucionado']);
        $this->emergencia(['criticidad' => 'CRITICA', 'criticidad_sugerida' => 'ALTA', 'fecha_asignacion' => '2026-11-20 08:30:00']);
        $this->emergencia(['criticidad' => 'MEDIA', 'criticidad_sugerida' => 'BAJA']);
        Carbon::setTestNow('2026-10-01 08:00:00');
        $this->emergencia(['criticidad' => 'BAJA', 'criticidad_sugerida' => 'BAJA']); // fuera del rango
        Carbon::setTestNow('2026-11-22 10:00:00');

        $filas = $this->getJson('/api/reportes/combinados/atencion_emergencias?desde=2026-11-01&hasta=2026-11-30')->assertOk()->json('data.filas');

        $this->assertSame(['Crítica', 'Media', 'TOTAL'], array_column($filas, 'criticidad'));
        $this->assertEquals(['cantidad' => 2, 'min_asignacion' => 20, 'min_solucion' => 60, 'con_sugerencia' => 2, 'acierto_pct' => 50], array_intersect_key($filas[0], array_flip(['cantidad', 'min_asignacion', 'min_solucion', 'con_sugerencia', 'acierto_pct'])));
        $this->assertEquals(33.3, $filas[2]['acierto_pct']);

        $this->assertCount(1, $this->getJson('/api/reportes/combinados/atencion_emergencias?criticidad=MEDIA')->json('data.filas'));
        $this->get('/api/reportes/combinados/atencion_emergencias?formato=csv')->assertOk();
        $this->get('/api/reportes/combinados/atencion_emergencias?formato=pdf')->assertOk()->assertHeader('content-type', 'application/pdf');
    }
}
