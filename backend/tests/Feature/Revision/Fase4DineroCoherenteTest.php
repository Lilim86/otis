<?php

namespace Tests\Feature\Revision;

use App\Models\Cobranza;
use App\Models\Contrato;
use App\Models\CuotaContrato;
use App\Models\Edificio;
use App\Models\Empresa;
use App\Models\PagoCliente;
use App\Models\Persona;
use App\Models\User;
use App\Services\CobradorService;
use App\Services\CobranzaService;
use App\Services\DashboardService;
use App\Services\Ingenieria\CobranzaAnaliticaService;
use Database\Seeders\PermisosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Revisión integral – Fase 4: dinero coherente (obs. 29–33). */
class Fase4DineroCoherenteTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Empresa $empresa;

    private Persona $cobrador;

    private Contrato $contrato;

    /** @var array<int, CuotaContrato> */
    private array $cuotas;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        $this->admin = User::create(['name' => 'Admin', 'username' => 'admin', 'email' => 'admin@otis.com', 'password' => 'secret123']);
        Sanctum::actingAs($this->admin);

        $this->cobrador = Persona::create(['tipo_documento' => 'CI', 'numero_documento' => 'COB-1', 'primer_apellido' => 'Rojas', 'nombres' => 'Ana', 'tipo_persona' => 'COBRADOR', 'telefono_celular' => '70000000', 'correo_personal' => 'cob@example.com']);
        $this->empresa = Empresa::create(['denominacion' => 'CLIENTE', 'nit' => '100', 'tipo_empresa' => 'CLIENTE']);
        $edificio = Edificio::create(['codigo_edificio' => 'E-1', 'denominacion' => 'TORRE', 'tipo_edificacion' => 'X', 'empresa_id' => $this->empresa->id, 'cobrador_id' => $this->cobrador->id]);
        $this->contrato = $this->contratoAprobado(['codigo_contrato' => 'C-1', 'empresa_id' => $this->empresa->id, 'edificio_id' => $edificio->id, 'fecha_inicio' => today()->subMonths(3)->toDateString(), 'fecha_fin' => today()->addMonths(9)->toDateString(), 'monto_total' => 4000]);

        // Dos vencidas, una que vence pronto y una lejana: 1000 cada una.
        foreach ([1 => -60, 2 => -20, 3 => 10, 4 => 90] as $n => $dias) {
            $this->cuotas[$n] = CuotaContrato::create(['contrato_id' => $this->contrato->id, 'nro_cuota' => $n, 'fecha_cuota' => today()->addDays($dias)->toDateString(), 'monto_bs' => 1000, 'estado_cuota' => 'PENDIENTE']);
        }
    }

    private function cobranza(CuotaContrato $cuota, float $monto, array $extra = []): Cobranza
    {
        return Cobranza::create($extra + [
            'contrato_id' => $this->contrato->id, 'cuota_id' => $cuota->id, 'concepto' => "Cuota {$cuota->nro_cuota}",
            'monto_facturado' => $monto, 'cobrado_bs' => $monto, 'fecha_cobro' => today()->toDateString(), 'metodo_pago' => 'EFECTIVO',
        ])->refresh();
    }

    public function test_el_saldo_es_el_mismo_en_el_panel_el_portal_el_cobrador_y_el_analisis(): void
    {
        app(CobranzaService::class)->aprobar($this->cobranza($this->cuotas[1], 1000)); // cuota 1 pagada
        $this->cobranza($this->cuotas[2], 400); // en REG: no cuenta como cobrado

        // Vencido = cuota 2 (1000, la REG no descuenta) · por vencer = cuotas 3 y 4 · por cobrar = 3000.
        $panel = collect(app(DashboardService::class)->resumen($this->admin)['clientes'])->firstWhere('id', $this->empresa->id);
        $this->assertSame([3000.0, 1000.0], [$panel['por_cobrar_bs'], $panel['vencido_bs']]);

        $ruta = app(CobradorService::class)->ruta($this->cobrador->id);
        $this->assertSame([1000.0, 3000.0], [$ruta['resumen']['vencido'], $ruta['resumen']['saldo_total']]);

        $analisis = collect(app(CobranzaAnaliticaService::class)->analizar()['clientes'])->firstWhere('empresa_id', $this->empresa->id);
        $this->assertSame([1000.0, 3000.0], [$analisis['saldo_vencido'], $analisis['por_cobrar']]);

        $this->seed(PermisosSeeder::class);
        $cliente = User::create(['name' => 'Cliente', 'username' => 'cli', 'email' => 'c@x.com', 'password' => 'secret123', 'empresa_id' => $this->empresa->id]);
        $cliente->assignRole('Cliente');
        Sanctum::actingAs($cliente);
        $portal = $this->getJson('/api/portal/resumen')->assertOk();
        $this->assertSame([3000, 1000], [(int) $portal->json('data.saldo_pendiente_bs'), (int) $portal->json('data.vencido_bs')]);

        // En el portal, la cuota 2 debe 1000 pero solo se pueden pagar 600 (400 ya están en trámite).
        $c2 = collect($this->getJson('/api/portal/cuotas')->json('data'))->firstWhere('id', $this->cuotas[2]->id);
        $this->assertSame([1000, 600], [(int) $c2['saldo'], (int) $c2['disponible']]);
    }

    public function test_factura_y_recibo_solo_para_cobranzas_aprobadas_y_la_cuota_solo_se_cobra_con_lo_aprobado(): void
    {
        $reg = $this->cobranza($this->cuotas[1], 1000);
        $this->cuotas[1]->actualizarPorCobros();
        $this->assertSame('FACTURADA', $this->cuotas[1]->refresh()->estado_cuota); // en trámite, no cobrada

        $this->get("/api/comprobantes/cobranzas/{$reg->id}/recibo")->assertStatus(422);
        $this->get("/api/comprobantes/cobranzas/{$reg->id}/factura")->assertStatus(422);
        $this->postJson("/api/comprobantes/cobranzas/{$reg->id}/enviar", ['tipo' => 'recibo', 'correo' => 'x@example.com'])->assertStatus(422);

        $this->postJson("/api/cobranzas/{$reg->id}/aprobar")->assertOk()->assertJsonPath('data.estado_registro', 'APR');
        $this->assertSame('COBRADA', $this->cuotas[1]->refresh()->estado_cuota);
        $this->get("/api/comprobantes/cobranzas/{$reg->id}/recibo")->assertOk();

        // Aprobada ya no se edita ni se borra: se anula, y la cuota se reabre.
        $this->putJson("/api/cobranzas/{$reg->id}", ['cobrado_bs' => 1])->assertStatus(409);
        $this->deleteJson("/api/cobranzas/{$reg->id}")->assertStatus(409);
        $this->postJson("/api/cobranzas/{$reg->id}/anular")->assertOk();
        $this->assertSame('PENDIENTE', $this->cuotas[1]->refresh()->estado_cuota);
    }

    public function test_anular_un_pago_aprobado_anula_su_cobranza_y_reabre_la_cuota(): void
    {
        $pago = PagoCliente::create([
            'empresa_id' => $this->empresa->id, 'contrato_id' => $this->contrato->id, 'cuota_id' => $this->cuotas[1]->id, 'user_id' => $this->admin->id,
            'monto_bs' => 1000, 'fecha_pago' => today()->toDateString(), 'nro_transaccion' => 'TRX-1', 'cuenta_destino' => '111', 'metodo_pago' => 'TRANSFERENCIA',
        ]);
        $pago->forceFill(['comprobante_path' => UploadedFile::fake()->create('c.pdf', 10, 'application/pdf')->store('pagos')])->save();

        $this->postJson("/api/pagos-clientes/{$pago->id}/aprobar")->assertOk();
        $cobranza = Cobranza::findOrFail($pago->refresh()->cobranza_id);
        $this->assertSame(['APR', 'COBRADA', 'TRANSFERENCIA'], [$cobranza->estado_registro, $this->cuotas[1]->refresh()->estado_cuota, $cobranza->metodo_pago]);
        $this->assertNotNull($cobranza->nro_recibo);

        $this->postJson("/api/pagos-clientes/{$pago->id}/anular", ['motivo_rechazo' => 'La transferencia fue revertida por el banco'])->assertOk();
        $this->assertSame(['ANL', 'ANL', 'PENDIENTE'], [$pago->refresh()->estado_registro, $cobranza->refresh()->estado_registro, $this->cuotas[1]->refresh()->estado_cuota]);
    }

    public function test_correlativo_unico_de_recibos_y_el_talonario_como_referencia(): void
    {
        $servicio = app(CobranzaService::class);
        $a = $servicio->aprobar($this->cobranza($this->cuotas[1], 1000, ['nro_talonario' => '000123']));
        $b = $servicio->aprobar($this->cobranza($this->cuotas[2], 1000));
        $pendiente = $this->cobranza($this->cuotas[3], 1000);

        $this->assertSame(['00000001', '00000002', null], [$a->nro_recibo, $b->nro_recibo, $pendiente->nro_recibo]);
        $this->assertSame('000123', $a->nro_talonario);

        // El número del recibo no se escribe a mano.
        $this->postJson('/api/cobranzas', ['contrato_id' => $this->contrato->id, 'cuota_id' => $this->cuotas[4]->id, 'concepto' => 'X', 'monto_facturado' => 10, 'cobrado_bs' => 10, 'fecha_cobro' => today()->toDateString(), 'metodo_pago' => 'EFECTIVO', 'nro_recibo' => '99999999'])->assertCreated();
        $this->assertNull(Cobranza::latest('id')->first()->nro_recibo);
    }

    public function test_toda_cobranza_dice_su_forma_de_pago_y_el_recibo_la_muestra(): void
    {
        $this->postJson('/api/cobranzas', ['contrato_id' => $this->contrato->id, 'concepto' => 'X', 'monto_facturado' => 10, 'fecha_cobro' => today()->toDateString()])
            ->assertStatus(422)->assertJsonValidationErrors('metodo_pago');

        $c = app(CobranzaService::class)->aprobar($this->cobranza($this->cuotas[1], 1000, ['metodo_pago' => 'TRANSFERENCIA']));
        $forma = app(\App\Services\ComprobanteService::class)->datos($c, 'recibo')['forma'];
        $this->assertSame([false, 'X'], [$forma['efectivo'], $forma['transferencia']]);
    }
}
