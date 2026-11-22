<?php

namespace Tests\Feature\Api;

use App\Models\Asistencia;
use App\Models\Cargo;
use App\Models\Personal;
use App\Models\Planilla;
use App\Models\Profesion;
use App\Models\User;
use App\Services\RrhhService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RecursosHumanosApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-18 10:00:00');
        config(['sofia.rrhh.salario_minimo' => 2750, 'sofia.mantenimiento.feriados' => ['11-02']]);
        Sanctum::actingAs(User::create(['name' => 'Admin', 'username' => 'admin', 'email' => 'admin@otis.com', 'password' => 'secret123']));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function empleado(array $datos = []): Personal
    {
        return Personal::create($datos + [
            'cargo_id' => Cargo::firstOrCreate(['nombre' => 'CONTADOR'])->id, 'profesion_id' => Profesion::firstOrCreate(['nombre' => 'LIC. AUDITORÍA'])->id,
            'ci' => (string) random_int(100000, 999999), 'nombres' => 'Ana', 'apellidos' => 'Rojas',
            'fecha_ingreso' => '2019-03-01', 'haber_basico_bs' => 5000,
        ]);
    }

    public function test_antiguedad_bono_y_vacaciones_segun_ley(): void
    {
        $rrhh = app(RrhhService::class);
        $p = $this->empleado();

        $this->assertSame(['anios' => 7, 'meses' => 8, 'dias' => 18], array_slice($rrhh->antiguedad($p), 0, 3));
        // 7 años: 11 % de 3 salarios mínimos.
        $this->assertSame(907.5, $rrhh->bonoAntiguedad($p));
        // Años 1 a 5: 15 días; 6 y 7: 20 días.
        $this->assertSame(115, $rrhh->vacaciones($p)['ganadas']);
        // Solo se acumulan 2 gestiones (años 6 y 7: 20 + 20); lo demás prescribió.
        $this->assertSame([40.0, 75.0], [$rrhh->vacaciones($p)['saldo'], $rrhh->vacaciones($p)['vencidas']]);
        $this->assertSame(0.0, $rrhh->bonoAntiguedad($this->empleado(['fecha_ingreso' => '2025-01-10'])));
        $this->assertSame(0, $rrhh->vacaciones($this->empleado(['fecha_ingreso' => '2026-01-10']))['ganadas']);
    }

    public function test_planilla_calcula_aportes_rc_iva_faltas_atrasos_y_horas_extra(): void
    {
        $ana = $this->empleado();
        $gerente = $this->empleado(['nombres' => 'Luis', 'apellidos' => 'Zeballos', 'fecha_ingreso' => '2026-01-05', 'haber_basico_bs' => 20000]);
        $this->empleado(['nombres' => 'Sin', 'apellidos' => 'Legajo', 'fecha_ingreso' => null, 'haber_basico_bs' => 0]);
        $this->empleado(['nombres' => 'Se', 'apellidos' => 'Fue', 'fecha_ingreso' => '2020-01-01', 'haber_basico_bs' => 4000])
            ->forceFill(['fecha_retiro' => '2026-09-30'])->save();

        // Ana: un día de falta, 30 minutos de atraso y 2 horas extra en octubre.
        $this->postJson('/api/asistencias', ['personal_id' => $ana->id, 'fecha' => '2026-10-05', 'tipo' => 'FALTA'])->assertCreated();
        $this->postJson('/api/asistencias', ['personal_id' => $ana->id, 'fecha' => '2026-10-06', 'tipo' => 'PRESENTE', 'hora_entrada' => '09:00', 'hora_salida' => '18:30', 'horas_extra' => 2])
            ->assertCreated()->assertJsonPath('data.minutos_atraso', 30);
        // Dentro de la tolerancia no hay atraso.
        $this->postJson('/api/asistencias', ['personal_id' => $ana->id, 'fecha' => '2026-10-07', 'tipo' => 'PRESENTE', 'hora_entrada' => '08:38'])->assertJsonPath('data.minutos_atraso', 0);
        $this->postJson('/api/asistencias', ['personal_id' => $ana->id, 'fecha' => '2026-10-07', 'tipo' => 'PRESENTE', 'hora_entrada' => '08:30'])->assertJsonValidationErrors('fecha');

        $r = $this->postJson('/api/planillas/generar', ['periodo' => '2026-10'])->assertOk()->assertJsonCount(2, 'data.detalles');
        $filas = collect($r->json('data.detalles'))->keyBy('personal_id');

        $a = $filas[$ana->id];
        $this->assertSame(29, $a['dias_trabajados']);
        $this->assertEquals(877.25, $a['bono_antiguedad_bs']);       // 907,50 x 29/30
        $this->assertEquals(83.33, $a['horas_extra_bs']);            // 2 h x 5000/240 x 2
        $this->assertEquals(5793.92, $a['total_ganado_bs']);         // 4833,333 + 877,25 + 83,333 (se redondea al final)
        $this->assertEquals(736.41, $a['afp_bs']);                   // 12,71 %
        $this->assertEquals(0, $a['rc_iva_bs']);                     // no pasa de 4 salarios mínimos netos
        $this->assertEquals(10.42, $a['faltas_atrasos_bs']);         // 30 min x 5000/240/60
        $this->assertEquals(5047.09, $a['liquido_bs']);

        $g = $filas[$gerente->id];
        $this->assertEquals(20000, $g['total_ganado_bs']);
        $this->assertEquals(2542, $g['afp_bs']);
        $this->assertEquals(70, $g['aporte_solidario_bs']);          // 1 % de lo que pasa de 13.000
        $this->assertEquals(830.44, $g['rc_iva_bs']);                // 13 % x (17.388 - 5.500) - 13 % x 5.500
        $this->assertEquals(3342, $g['patronal_bs']);                // 16,71 % a cargo de la empresa

        // RRHH carga un anticipo y la fila se recalcula; aprobada, ya no se toca.
        $planilla = $r->json('data.id');
        $this->assertEquals(15557.56, $this->patchJson("/api/planillas/{$planilla}/detalles/{$g['id']}", ['otros_ingresos_bs' => 0, 'anticipos_bs' => 1000])->assertOk()->json('data.liquido_bs'));
        $this->postJson('/api/planillas/generar', ['periodo' => '2026-10'])->assertOk(); // regenerar conserva el anticipo
        $this->assertEquals(1000, Planilla::find($planilla)->detalles()->where('personal_id', $gerente->id)->value('anticipos_bs'));

        $this->get("/api/planillas/{$planilla}/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get("/api/planillas/{$planilla}/boletas")->assertOk()->assertHeader('content-type', 'application/pdf');

        $this->postJson("/api/planillas/{$planilla}/aprobar")->assertOk();
        $this->postJson('/api/planillas/generar', ['periodo' => '2026-10'])->assertJsonValidationErrors('periodo');
        $fila = Planilla::find($planilla)->detalles()->where('personal_id', $gerente->id)->value('id'); // regenerar recrea las filas
        $this->patchJson("/api/planillas/{$planilla}/detalles/{$fila}", ['otros_ingresos_bs' => 0, 'anticipos_bs' => 0])->assertStatus(409);
    }

    public function test_aguinaldo_proporcional_y_sin_descuentos(): void
    {
        $this->empleado(['nombres' => 'Nuevo', 'fecha_ingreso' => '2026-07-01', 'haber_basico_bs' => 3600]);
        $this->empleado(['nombres' => 'Recien', 'fecha_ingreso' => '2026-11-01', 'haber_basico_bs' => 3600]); // menos de 90 días

        $r = $this->postJson('/api/planillas/generar', ['periodo' => '2026-12', 'tipo' => 'AGUINALDO'])->assertOk()->assertJsonCount(1, 'data.detalles');
        // 184 días de 360: 3600 x 184/360.
        $this->assertEquals(1840, $r->json('data.detalles.0.liquido_bs'));
        $this->assertEquals(0, $r->json('data.detalles.0.descuentos_bs'));
    }

    public function test_vacacion_aprobada_marca_la_asistencia_y_no_pasa_del_saldo(): void
    {
        $p = $this->empleado(['fecha_ingreso' => '2025-03-01']); // un año cumplido: 15 días

        $id = $this->postJson('/api/ausencias', ['personal_id' => $p->id, 'tipo' => 'VACACION', 'fecha_inicio' => '2026-10-30', 'fecha_fin' => '2026-11-04'])
            ->assertCreated()->assertJsonPath('data.dias_habiles', 3)->json('data.id'); // vie 30, lun 2 es feriado, mar 3, mié 4
        $this->postJson("/api/ausencias/{$id}/aprobar")->assertOk();
        $this->assertSame(['VACACION', 'VACACION', 'VACACION'], Asistencia::where('personal_id', $p->id)->orderBy('fecha')->pluck('tipo')->all());

        $mucho = $this->postJson('/api/ausencias', ['personal_id' => $p->id, 'tipo' => 'VACACION', 'fecha_inicio' => '2026-12-01', 'fecha_fin' => '2026-12-31'])->json('data.id');
        $this->postJson("/api/ausencias/{$mucho}/aprobar")->assertJsonValidationErrors('dias_habiles');

        $this->getJson("/api/personal/{$p->id}/legajo")->assertOk()->assertJsonPath('data.vacaciones.saldo', 12);
    }

    public function test_un_permiso_sin_goce_descuenta_dias_de_la_planilla(): void
    {
        $p = $this->empleado();
        $id = $this->postJson('/api/ausencias', ['personal_id' => $p->id, 'tipo' => 'PERMISO', 'con_goce' => false, 'fecha_inicio' => '2026-10-12', 'fecha_fin' => '2026-10-13'])->json('data.id');
        $this->postJson("/api/ausencias/{$id}/aprobar")->assertOk();

        $this->postJson('/api/planillas/generar', ['periodo' => '2026-10'])->assertJsonPath('data.detalles.0.dias_trabajados', 28);
    }

    public function test_retiro_con_finiquito(): void
    {
        $p = $this->empleado(['fecha_ingreso' => '2023-11-19', 'haber_basico_bs' => 6000]);
        $rrhh = app(RrhhService::class);

        // Simulación sin dar de baja: renuncia con 2 años, 11 meses y 30 días.
        $sim = $this->getJson("/api/personal/{$p->id}/legajo?motivo=RENUNCIA&fecha=2026-11-17")->assertOk()->json('data.finiquito');
        $this->assertSame('Indemnización por tiempo de servicio', $sim['conceptos'][0]['concepto']);
        $this->assertNotContains('Desahucio', array_column($sim['conceptos'], 'concepto'));

        $r = $this->putJson("/api/personal/{$p->id}/retiro", ['fecha_retiro' => '2026-11-18', 'motivo_retiro' => 'DESPIDO'])->assertOk();
        $conceptos = collect($r->json('data.conceptos'))->keyBy('concepto');
        // Exactamente 3 años: promedio = 6000 + 5 % de 3 SMN (412,50) = 6412,50.
        $this->assertEquals(6412.5 * 3, $conceptos['Indemnización por tiempo de servicio']['monto']);
        $this->assertEquals(6412.5 * 3, $conceptos['Desahucio']['monto']);
        $this->assertTrue($conceptos->has('Aguinaldo (duodécimas)'));
        $this->assertTrue($conceptos->has('Vacaciones no gozadas'));

        $p->refresh();
        $this->assertSame(['2026-11-18', 'DESPIDO', false], [$p->fecha_retiro->toDateString(), $p->motivo_retiro, (bool) $p->estado]);
        $this->assertEquals($r->json('data.total'), $p->finiquito_bs);
        $this->putJson("/api/personal/{$p->id}/retiro", ['fecha_retiro' => '2026-11-18', 'motivo_retiro' => 'DESPIDO'])->assertStatus(409);
        $this->get("/api/personal/{$p->id}/finiquito")->assertOk()->assertHeader('content-type', 'application/pdf');

        // Con causa justificada no hay indemnización ni desahucio.
        $otro = $this->empleado(['fecha_ingreso' => '2023-11-19']);
        $this->assertNotContains('Indemnización por tiempo de servicio', array_column($rrhh->finiquito($otro, Carbon::parse('2026-11-18'), 'DESPIDO_CAUSA')['conceptos'], 'concepto'));
    }

    public function test_el_legajo_valida_el_salario_minimo_y_el_contrato_a_plazo(): void
    {
        $base = ['cargo_id' => Cargo::firstOrCreate(['nombre' => 'X'])->id, 'profesion_id' => Profesion::firstOrCreate(['nombre' => 'Y'])->id, 'ci' => '777', 'nombres' => 'A', 'apellidos' => 'B'];

        $this->postJson('/api/personal', $base + ['haber_basico_bs' => 2000])->assertJsonValidationErrors('haber_basico_bs');
        $this->postJson('/api/personal', $base + ['tipo_contrato' => 'PLAZO_FIJO', 'fecha_ingreso' => '2026-01-01'])->assertJsonValidationErrors('fin_contrato');
        $this->postJson('/api/personal', $base + ['haber_basico_bs' => 3500, 'fecha_ingreso' => '2026-01-01'])->assertCreated()->assertJsonPath('data.tipo_contrato', 'INDEFINIDO');
    }
}
