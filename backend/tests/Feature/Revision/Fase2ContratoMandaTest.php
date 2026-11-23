<?php

namespace Tests\Feature\Revision;

use App\Models\Contrato;
use App\Models\CuotaContrato;
use App\Models\Edificio;
use App\Models\Empresa;
use App\Models\Equipo;
use App\Models\Persona;
use App\Models\User;
use App\Models\VisitaMantenimiento;
use App\Services\CronogramaService;
use App\Services\DashboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Revisión integral – Fase 2: el contrato manda (obs. 14, 19–26). */
class Fase2ContratoMandaTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresa;

    private Edificio $edificio;

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs(User::create(['name' => 'Admin', 'username' => 'admin', 'email' => 'admin@otis.com', 'password' => 'secret123']));
        $this->empresa = Empresa::create(['denominacion' => 'CLIENTE', 'nit' => '100', 'tipo_empresa' => 'CLIENTE']);
        $this->edificio = Edificio::create(['codigo_edificio' => 'ING-01', 'denominacion' => 'HOTEL', 'tipo_edificacion' => 'HOTEL', 'empresa_id' => $this->empresa->id]);
    }

    private function equipo(string $codigo): Equipo
    {
        return Equipo::create(['codigo' => $codigo, 'descripcion' => 'Ascensor', 'edificio_id' => $this->edificio->id]);
    }

    private function contrato(array $extra = []): Contrato
    {
        return Contrato::create($extra + [
            'codigo_contrato' => 'C-1', 'empresa_id' => $this->empresa->id, 'edificio_id' => $this->edificio->id,
            'fecha_inicio' => '2026-12-01', 'fecha_fin' => '2027-11-30', 'monto_total' => 1000,
        ]);
    }

    public function test_aprobar_genera_cuotas_que_suman_el_monto_y_el_cronograma_con_la_primera_visita_temprana(): void
    {
        $contrato = $this->contrato();
        $contrato->equipos()->attach($this->equipo('ING-01-ASC-1'));

        $this->postJson("/api/contratos/{$contrato->id}/aprobar")->assertOk()->assertJsonPath('data.estado_registro', 'APR');

        $cuotas = CuotaContrato::where('contrato_id', $contrato->id)->orderBy('nro_cuota')->get();
        $this->assertCount(12, $cuotas);
        $this->assertSame(1000.0, round((float) $cuotas->sum('monto_bs'), 2));
        $this->assertSame([83.33, 83.37], [(float) $cuotas->first()->monto_bs, (float) $cuotas->last()->monto_bs]); // redondeo en la última

        // Primera visita dentro de los primeros 5 días hábiles (1/12/2026 es martes → a más tardar el 7/12).
        $primera = VisitaMantenimiento::where('contrato_id', $contrato->id)->where('tipo', 'PREVENTIVO')->orderBy('fecha_programada')->first();
        $this->assertNotNull($primera);
        $this->assertLessThanOrEqual('2026-12-07', $primera->fecha_programada->toDateString());
        $this->assertGreaterThanOrEqual('2026-12-01', $primera->fecha_programada->toDateString());

        // Volver a aprobar no duplica nada (y un contrato APR ya no se aprueba otra vez).
        $this->postJson("/api/contratos/{$contrato->id}/aprobar")->assertStatus(422);
        $this->assertSame(12, CuotaContrato::where('contrato_id', $contrato->id)->count());
    }

    public function test_el_intervalo_del_contrato_manda_sobre_el_de_config(): void
    {
        $mensual = $this->contrato(['intervalo_dias_habiles' => 21]);
        $porDefecto = $this->contrato(['codigo_contrato' => 'C-2']);
        $cronograma = app(CronogramaService::class);

        $this->assertGreaterThanOrEqual(11, count($cronograma->fechas($mensual)));
        $this->assertLessThan(count($cronograma->fechas($mensual)), count($cronograma->fechas($porDefecto)));
    }

    public function test_no_se_aprueba_sin_equipos_ni_con_un_equipo_en_otro_contrato_aprobado_que_se_cruza(): void
    {
        $sinEquipos = $this->contrato();
        $this->postJson("/api/contratos/{$sinEquipos->id}/aprobar")->assertStatus(422)->assertJsonValidationErrors('equipo_ids');

        $equipo = $this->equipo('ING-01-ASC-1');
        $vigente = $this->contratoAprobado(['codigo_contrato' => 'C-VIG', 'empresa_id' => $this->empresa->id, 'edificio_id' => $this->edificio->id, 'fecha_inicio' => '2026-06-01', 'fecha_fin' => '2027-05-31', 'monto_total' => 500]);
        $vigente->equipos()->attach($equipo);

        $sinEquipos->equipos()->attach($equipo);
        $this->postJson("/api/contratos/{$sinEquipos->id}/aprobar")->assertStatus(422)
            ->assertJsonValidationErrors('equipo_ids')->assertJsonPath('message', fn ($m) => str_contains($m, 'ING-01-ASC-1 (C-VIG)'));
        $this->assertSame('REG', $sinEquipos->fresh()->estado_registro);

        // Si no se cruzan las fechas, sí se aprueba.
        $despues = $this->contrato(['codigo_contrato' => 'C-3', 'fecha_inicio' => '2027-06-01', 'fecha_fin' => '2028-05-31']);
        $despues->equipos()->attach($equipo);
        $this->postJson("/api/contratos/{$despues->id}/aprobar")->assertOk();
    }

    public function test_los_equipos_del_contrato_se_guardan_desde_la_api_y_deben_ser_del_edificio(): void
    {
        $a = $this->equipo('ING-01-ASC-1');
        $otroEdificio = Edificio::create(['codigo_edificio' => 'X', 'denominacion' => 'OTRO', 'tipo_edificacion' => 'HOTEL']);
        $ajeno = Equipo::create(['codigo' => 'AJENO', 'descripcion' => 'x', 'edificio_id' => $otroEdificio->id]);
        $datos = ['empresa_id' => $this->empresa->id, 'edificio_id' => $this->edificio->id, 'fecha_inicio' => '2026-12-01', 'fecha_fin' => '2027-11-30', 'monto_total' => 1200];

        $this->postJson('/api/contratos', $datos + ['equipo_ids' => [$ajeno->id]])->assertStatus(422)->assertJsonValidationErrors('equipo_ids');
        $id = $this->postJson('/api/contratos', $datos + ['equipo_ids' => [$a->id]])->assertCreated()->json('data.id');
        $this->assertSame([$a->id], Contrato::find($id)->equipos()->pluck('equipos.id')->all());
    }

    public function test_un_edificio_o_empresa_anulados_no_admiten_contratos_visitas_emergencias_ni_cobranzas(): void
    {
        $contrato = $this->contratoAprobado(['codigo_contrato' => 'C-1', 'empresa_id' => $this->empresa->id, 'edificio_id' => $this->edificio->id, 'fecha_inicio' => today()->subMonth()->toDateString(), 'fecha_fin' => today()->addYear()->toDateString(), 'monto_total' => 1000]);
        $equipo = $this->equipo('ING-01-ASC-1');
        $this->edificio->forceFill(['estado_registro' => 'ANL'])->save();

        $this->postJson('/api/contratos', ['empresa_id' => $this->empresa->id, 'edificio_id' => $this->edificio->id, 'fecha_inicio' => '2027-01-01', 'fecha_fin' => '2027-12-31', 'monto_total' => 10])
            ->assertStatus(422)->assertJsonValidationErrors('edificio_id');
        $this->postJson('/api/visitas-mantenimiento', ['contrato_id' => $contrato->id, 'fecha_programada' => today()->toDateString()])
            ->assertStatus(422)->assertJsonValidationErrors('contrato_id');
        $this->postJson('/api/emergencias', ['equipo_id' => $equipo->id, 'descripcion_fallo' => 'No funciona'])
            ->assertStatus(422)->assertJsonValidationErrors('equipo_id');
        $this->postJson('/api/cobranzas', ['contrato_id' => $contrato->id, 'concepto' => 'Cuota', 'monto_facturado' => 10, 'fecha_cobro' => today()->toDateString()])
            ->assertStatus(422)->assertJsonValidationErrors('contrato_id');

        // Empresa anulada: tampoco admite contratos nuevos.
        $this->empresa->forceFill(['estado_registro' => 'ANL'])->save();
        $libre = Edificio::create(['codigo_edificio' => 'L', 'denominacion' => 'LIBRE', 'tipo_edificacion' => 'HOTEL']);
        $this->postJson('/api/contratos', ['empresa_id' => $this->empresa->id, 'edificio_id' => $libre->id, 'fecha_inicio' => '2027-01-01', 'fecha_fin' => '2027-12-31', 'monto_total' => 10])
            ->assertStatus(422)->assertJsonValidationErrors('empresa_id');
    }

    public function test_un_contrato_sin_aprobar_no_genera_visitas_ni_se_cobra(): void
    {
        $contrato = $this->contrato(['fecha_inicio' => today()->subMonth()->toDateString(), 'fecha_fin' => today()->addYear()->toDateString()]);

        $this->postJson('/api/visitas-mantenimiento/generar', ['contrato_id' => $contrato->id])->assertStatus(422);
        $this->postJson('/api/visitas-mantenimiento', ['contrato_id' => $contrato->id, 'fecha_programada' => today()->toDateString()])
            ->assertStatus(422)->assertJsonValidationErrors('contrato_id');
        $this->postJson('/api/cobranzas', ['contrato_id' => $contrato->id, 'concepto' => 'Cuota', 'monto_facturado' => 10, 'fecha_cobro' => today()->toDateString()])
            ->assertStatus(422)->assertJsonValidationErrors('contrato_id');
        $this->assertSame(0, VisitaMantenimiento::count());
    }

    public function test_las_cuotas_no_pasan_el_monto_y_se_ven_vencidas(): void
    {
        $contrato = $this->contrato();
        $this->postJson('/api/cuotas-contrato', ['contrato_id' => $contrato->id, 'nro_cuota' => 1, 'fecha_cuota' => '2026-01-10', 'monto_bs' => 700])->assertCreated();
        $this->postJson('/api/cuotas-contrato', ['contrato_id' => $contrato->id, 'nro_cuota' => 2, 'fecha_cuota' => '2099-01-10', 'monto_bs' => 400])
            ->assertStatus(422)->assertJsonValidationErrors('monto_bs')->assertJsonPath('message', 'Con esta cuota se pasaría del monto del contrato (Bs 1.000,00): quedan Bs 300,00 sin cuotas.');
        $this->postJson('/api/cuotas-contrato', ['contrato_id' => $contrato->id, 'nro_cuota' => 2, 'fecha_cuota' => '2099-01-10', 'monto_bs' => 300])->assertCreated();

        // El monto del contrato no puede bajar de lo que suman sus cuotas.
        $this->patchJson("/api/contratos/{$contrato->id}", ['monto_total' => 900])->assertStatus(422)->assertJsonValidationErrors('monto_total');

        $vencidas = $this->getJson('/api/cuotas-contrato?situacion=VENCIDA')->assertOk()->json('data');
        $this->assertCount(1, $vencidas);
        $this->assertSame(['VENCIDA', 'C-1'], [$vencidas[0]['situacion'], $vencidas[0]['contrato']['codigo_contrato']]);
        $this->assertSame(1000.0, (float) $this->getJson('/api/contratos')->json('data.0.total_cuotas_bs'));
    }

    public function test_aprobar_un_edificio_exige_contacto_tecnico_y_de_cobranza(): void
    {
        $this->postJson("/api/edificios/{$this->edificio->id}/aprobar")->assertStatus(422)
            ->assertJsonValidationErrors(['contacto_tecnico_id', 'contacto_cobranzas_id']);

        $persona = fn ($n) => Persona::create(['tipo_documento' => 'CI', 'numero_documento' => $n, 'primer_apellido' => 'Paz', 'nombres' => 'Ana', 'tipo_persona' => 'CONTACTO_CLIENTE', 'telefono_celular' => '70000000', 'correo_personal' => "ana{$n}@example.com"]);
        $this->edificio->forceFill(['contacto_tecnico_id' => $persona('1')->id, 'contacto_cobranzas_id' => $persona('2')->id])->save();
        $this->postJson("/api/edificios/{$this->edificio->id}/aprobar")->assertOk()->assertJsonPath('data.estado_registro', 'APR');
    }

    public function test_el_panel_solo_cuenta_contratos_aprobados_y_vigentes(): void
    {
        $this->contratoAprobado(['codigo_contrato' => 'C-APR', 'empresa_id' => $this->empresa->id, 'edificio_id' => $this->edificio->id, 'fecha_inicio' => today()->subMonth()->toDateString(), 'fecha_fin' => today()->addYear()->toDateString(), 'monto_total' => 5000]);
        $this->contrato(['codigo_contrato' => 'C-REG', 'monto_total' => 9000, 'fecha_inicio' => today()->subMonth()->toDateString(), 'fecha_fin' => today()->addYear()->toDateString()]);

        $r = app(DashboardService::class)->resumen();
        $this->assertSame([1, 5000.0], [$r['total_contratos'], $r['monto_contratos']]);
    }

    public function test_la_migracion_enlaza_cada_contrato_con_sus_equipos_por_codigo(): void
    {
        $propio = $this->equipo('ING-01-ASC-1');
        $delOtro = $this->equipo('ING-12-ASC-1');
        $c1 = $this->contrato(['codigo_contrato' => 'C-ING-01']);
        $c12 = $this->contrato(['codigo_contrato' => 'C-ING-12']);
        $demo = Edificio::create(['codigo_edificio' => 'DEMO-01', 'denominacion' => 'DEMO', 'tipo_edificacion' => 'HOTEL']);
        $d1 = Equipo::create(['codigo' => 'DEMO-ASC-01', 'descripcion' => 'x', 'edificio_id' => $demo->id]);
        $cDemo = $this->contrato(['codigo_contrato' => 'C-DEMO-001', 'edificio_id' => $demo->id]);
        DB::table('contrato_equipo')->delete();

        (fn () => $this->enlazarEquipos())->call(require database_path('migrations/2026_11_24_000002_el_contrato_manda.php'));

        $this->assertSame([$propio->id], $c1->equipos()->pluck('equipos.id')->all());
        $this->assertSame([$delOtro->id], $c12->equipos()->pluck('equipos.id')->all());
        $this->assertSame([$d1->id], $cDemo->equipos()->pluck('equipos.id')->all()); // sin coincidencia de código: los del edificio
    }
}
