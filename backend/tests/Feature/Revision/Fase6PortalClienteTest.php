<?php

namespace Tests\Feature\Revision;

use App\Models\Contrato;
use App\Models\Edificio;
use App\Models\Empresa;
use App\Models\Equipo;
use App\Models\User;
use App\Models\VisitaMantenimiento;
use Database\Seeders\PermisosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Revisión integral – Fase 6: portal del cliente (obs. 36–41). */
class Fase6PortalClienteTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $cliente;

    private Empresa $empresa;

    private Edificio $edificio;

    private Contrato $contrato;

    private Equipo $cubierto;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::create(['name' => 'Admin', 'username' => 'admin', 'email' => 'admin@otis.com', 'password' => 'secret123']);
        $this->seed(PermisosSeeder::class);
        $this->empresa = Empresa::create(['denominacion' => 'CLIENTE', 'nit' => '1', 'tipo_empresa' => 'CLIENTE']);
        $this->edificio = Edificio::create(['codigo_edificio' => 'E-1', 'denominacion' => 'TORRE', 'tipo_edificacion' => 'EDIFICIO_MIXTO', 'empresa_id' => $this->empresa->id]);
        $this->cubierto = Equipo::create(['codigo' => 'E-1-ASC-1', 'descripcion' => 'Ascensor A', 'edificio_id' => $this->edificio->id]);
        $this->contrato = $this->contratoAprobado(['codigo_contrato' => 'C-1', 'empresa_id' => $this->empresa->id, 'edificio_id' => $this->edificio->id, 'fecha_inicio' => today()->subMonth()->toDateString(), 'fecha_fin' => today()->addYear()->toDateString(), 'monto_total' => 1200]);
        $this->contrato->equipos()->attach($this->cubierto);

        $this->cliente = User::create(['name' => 'Cliente', 'username' => 'cli', 'email' => 'c@x.com', 'password' => 'secret123', 'empresa_id' => $this->empresa->id]);
        $this->cliente->assignRole('Cliente');
    }

    public function test_el_cliente_ve_solo_los_equipos_activos_cubiertos_por_su_contrato(): void
    {
        // Mismo edificio pero fuera del contrato, y uno cubierto pero dado de baja.
        Equipo::create(['codigo' => 'ASC-DEMO-01', 'descripcion' => 'Copia vieja', 'edificio_id' => $this->edificio->id]);
        $baja = Equipo::create(['codigo' => 'E-1-ASC-2', 'descripcion' => 'Ascensor B', 'edificio_id' => $this->edificio->id]);
        $this->contrato->equipos()->attach($baja);
        $baja->forceFill(['estado' => false])->save();

        Sanctum::actingAs($this->cliente);
        $this->assertSame(['E-1-ASC-1'], collect($this->getJson('/api/portal/equipos')->assertOk()->json('data.0.equipos'))->pluck('codigo')->all());
        $this->assertSame(1, $this->getJson('/api/portal/resumen')->json('data.equipos'));
    }

    public function test_vigente_solo_si_esta_aprobado_y_dentro_de_fechas(): void
    {
        $this->contratoAprobado(['codigo_contrato' => 'C-FUT', 'empresa_id' => $this->empresa->id, 'edificio_id' => $this->edificio->id, 'fecha_inicio' => today()->addMonth()->toDateString(), 'fecha_fin' => today()->addYears(2)->toDateString(), 'monto_total' => 10]);
        Contrato::create(['codigo_contrato' => 'C-REG', 'empresa_id' => $this->empresa->id, 'edificio_id' => $this->edificio->id, 'fecha_inicio' => today()->subMonth()->toDateString(), 'fecha_fin' => today()->addYear()->toDateString(), 'monto_total' => 10]);

        Sanctum::actingAs($this->cliente);
        $contratos = collect($this->getJson('/api/portal/contratos')->assertOk()->json('data'))->keyBy('codigo');
        $this->assertTrue($contratos['C-1']['vigente']);
        $this->assertFalse($contratos['C-FUT']['vigente']); // todavía no empieza
        $this->assertArrayNotHasKey('C-REG', $contratos->all()); // sin aprobar no sale
        $this->assertSame(1, $this->getJson('/api/portal/resumen')->json('data.contratos_vigentes'));
    }

    public function test_reprogramar_exige_la_fecha_nueva_y_la_visita_pasa_a_esa_fecha(): void
    {
        $visita = VisitaMantenimiento::create(['contrato_id' => $this->contrato->id, 'tipo' => 'PREVENTIVO', 'situacion' => 'PROGRAMADA', 'fecha_programada' => today()->subDays(6)->toDateString(), 'nro_visita' => 3]);
        Sanctum::actingAs($this->admin);

        $this->putJson("/api/visitas-mantenimiento/{$visita->id}", ['situacion' => 'REPROGRAMADA'])->assertUnprocessable()->assertJsonValidationErrors('fecha_reprogramada');

        $nueva = today()->addDays(5)->toDateString();
        $this->putJson("/api/visitas-mantenimiento/{$visita->id}", ['situacion' => 'REPROGRAMADA', 'fecha_reprogramada' => $nueva])->assertOk();
        $visita->refresh();
        $this->assertSame(['REPROGRAMADA', $nueva, today()->subDays(6)->toDateString()], [$visita->situacion, $visita->fecha_programada->toDateString(), $visita->fecha_programada_original->toDateString()]);

        // Aparece como próximo mantenimiento con su fecha nueva…
        Sanctum::actingAs($this->cliente);
        $r = $this->getJson('/api/portal/resumen')->assertOk();
        $this->assertSame([$visita->id, $nueva, 0], [$r->json('data.proxima_visita.id'), $r->json('data.proxima_visita.fecha_programada'), $r->json('data.visitas_atrasadas')]);

        // …y si esa fecha pasa sin realizarse, cuenta como atrasada.
        $visita->forceFill(['fecha_programada' => today()->subDay()->toDateString()])->saveQuietly();
        $this->assertSame(1, $this->getJson('/api/portal/resumen')->json('data.visitas_atrasadas'));
    }

    public function test_reportar_una_falla_exige_un_equipo_del_contrato(): void
    {
        $ajeno = Equipo::create(['codigo' => 'OTRO', 'descripcion' => 'Otro', 'edificio_id' => $this->edificio->id]);
        Sanctum::actingAs($this->cliente);

        $base = ['contrato_id' => $this->contrato->id, 'descripcion' => 'El ascensor hace un ruido fuerte al frenar'];
        $this->postJson('/api/portal/mantenimientos/solicitar', $base)->assertUnprocessable()->assertJsonValidationErrors('equipo_id');
        $this->postJson('/api/portal/mantenimientos/solicitar', $base + ['equipo_id' => $ajeno->id])->assertUnprocessable();
        $id = $this->postJson('/api/portal/mantenimientos/solicitar', $base + ['equipo_id' => $this->cubierto->id])->assertCreated()->json('data.id');
        $this->assertSame($this->cubierto->id, VisitaMantenimiento::find($id)->equipo_id);
    }
}
