<?php

namespace Tests\Feature\Revision;

use App\Models\Almacen;
use App\Models\Cargo;
use App\Models\Contrato;
use App\Models\Departamento;
use App\Models\Edificio;
use App\Models\Emergencia;
use App\Models\Empresa;
use App\Models\Equipo;
use App\Models\Insumo;
use App\Models\MovimientoAlmacen;
use App\Models\OrdenMantenimiento;
use App\Models\Pais;
use App\Models\Personal;
use App\Models\Profesion;
use App\Models\User;
use App\Services\Datos\UnificacionEquiposService;
use App\Services\TableroTecnicosService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Revisión integral – Fase 1: un solo dato para cada cosa (obs. 1–6, 10, 57). */
class Fase1UnDatoTest extends TestCase
{
    use RefreshDatabase;

    private function ingresar(): User
    {
        $u = User::create(['name' => 'Admin', 'username' => 'admin', 'email' => 'admin@otis.com', 'password' => 'secret123']);
        Sanctum::actingAs($u);

        return $u;
    }

    private function personal(string $nombres, string $cargo, array $extra = []): Personal
    {
        return Personal::create($extra + [
            'ci' => uniqid(), 'nombres' => $nombres, 'apellidos' => 'Prueba',
            'cargo_id' => Cargo::firstOrCreate(['nombre' => $cargo])->id, 'profesion_id' => Profesion::firstOrCreate(['nombre' => 'X'])->id,
        ]);
    }

    public function test_unificar_equipos_mueve_emergencias_ordenes_e_insumos_al_equipo_real(): void
    {
        $edificio = Edificio::create(['codigo_edificio' => 'ING-01', 'denominacion' => 'HOTEL PRESIDENTE', 'tipo_edificacion' => 'EDIFICIO_DEPARTAMENTOS']);
        $real = Equipo::create(['codigo' => 'ING-01-ASC-1', 'descripcion' => 'Ascensor 1', 'edificio_id' => $edificio->id]);
        $real->forceFill(['estado_registro' => 'APR'])->save();
        $otro = Equipo::create(['codigo' => 'ING-12-ASC-1', 'descripcion' => 'Ascensor del otro contrato', 'edificio_id' => $edificio->id]);
        $copia = Equipo::create(['codigo' => 'ASC-ING-01', 'descripcion' => 'Copia', 'edificio_id' => $edificio->id, 'modelo' => 'Gen2']);
        $copia->forceFill(['origen_migracion' => 'CREADO', 'ascensor_origen_id' => 7])->save();

        $emergencia = Emergencia::create(['equipo_id' => $copia->id, 'gravedad' => 'Leve', 'descripcion_fallo' => 'ruido']);
        $orden = OrdenMantenimiento::create(['codigo_orden' => 'OM-1', 'equipo_id' => $copia->id, 'equipo_ascensor' => 'ASC-ING-01', 'fecha_programada' => '2026-11-01', 'descripcion_trabajo' => 'x']);
        $insumo = Insumo::create(['codigo' => 'I-1', 'descripcion' => 'Rodillo', 'tipo' => 'REPUESTO']);
        DB::table('equipo_insumos')->insert(['equipo_id' => $copia->id, 'insumo_id' => $insumo->id, 'cantidad' => 2]);

        $r = app(UnificacionEquiposService::class)->unificar();

        $this->assertSame($real->id, $emergencia->fresh()->equipo_id);
        $this->assertSame([$real->id, 'ING-01-ASC-1'], [$orden->fresh()->equipo_id, $orden->fresh()->equipo_ascensor]);
        $this->assertSame($real->id, (int) DB::table('equipo_insumos')->value('equipo_id'));
        // La copia queda dada de baja; el real hereda la equivalencia y el modelo.
        $copia = Equipo::withTrashed()->find($copia->id);
        $this->assertSame(['ANL', false, 'UNIFICADO'], [$copia->estado_registro, (bool) $copia->estado, $copia->origen_migracion]);
        $this->assertTrue($copia->trashed());
        $this->assertSame([7, 'Gen2'], [(int) $real->fresh()->ascensor_origen_id, $real->fresh()->modelo]);
        // Había dos equipos posibles: se eligió el aprobado y el caso queda para revisar.
        $this->assertSame('ING-01-ASC-1', $r['revisar'][0]['elegido']);
        $this->assertStringContainsString('ING-12-ASC-1', $r['revisar'][0]['otros']);
        $this->assertFalse($otro->fresh()->trashed());

        // Repetible: la segunda vez no hay nada por unir.
        $this->assertSame([], app(UnificacionEquiposService::class)->unificar()['unidos']);
        $this->artisan('otis:unificar-equipos --simular')->assertSuccessful();
    }

    public function test_emergencia_no_acepta_un_equipo_dado_de_baja(): void
    {
        $this->ingresar();
        $edificio = Edificio::create(['codigo_edificio' => 'E-1', 'denominacion' => 'EDIFICIO', 'tipo_edificacion' => 'EDIFICIO_DEPARTAMENTOS']);
        $baja = Equipo::create(['codigo' => 'BAJA', 'descripcion' => 'x', 'edificio_id' => $edificio->id]);
        $baja->forceFill(['estado_registro' => 'ANL', 'estado' => false])->save();

        $this->postJson('/api/emergencias', ['equipo_id' => $baja->id, 'descripcion_fallo' => 'No funciona'])
            ->assertStatus(422)->assertJsonValidationErrors('equipo_id');
    }

    public function test_tecnico_es_personal_activo_con_cargo_tecnico_en_todo_el_sistema(): void
    {
        config(['sofia.cargos_tecnicos' => ['TECNICO']]);
        $tecnico = $this->personal('Rosa', 'Técnico'); // con tilde y en minúsculas también cuenta
        $sinUsuario = $this->personal('Marco', 'TECNICO');
        $contadora = $this->personal('Patricia', 'CONTADORA');
        $retirado = $this->personal('Pedro', 'TECNICO');
        $retirado->forceFill(['fecha_retiro' => '2026-01-01'])->save();
        // Antes contaba como técnico quien tuviera usuario: la contadora con usuario ya no aparece.
        User::create(['name' => 'Patricia', 'username' => 'patricia', 'email' => 'p@x.com', 'password' => 'secret123', 'personal_id' => $contadora->id]);

        $ids = app(TableroTecnicosService::class)->tecnicos()->pluck('id')->sort()->values()->all();
        $this->assertSame([$tecnico->id, $sinUsuario->id], $ids);
        $this->assertTrue($tecnico->esTecnico());
        $this->assertFalse($contadora->esTecnico());

        $this->ingresar();
        $lista = collect($this->getJson('/api/personal?all=1&tecnicos=1')->assertOk()->json('data'))->pluck('id')->sort()->values()->all();
        $this->assertSame([$tecnico->id, $sinUsuario->id], $lista);

        // La visita no acepta como técnico a quien no lo es.
        $empresa = Empresa::create(['denominacion' => 'CLIENTE', 'nit' => '1', 'tipo_empresa' => 'PRIVADA']);
        $edificio = Edificio::create(['codigo_edificio' => 'E-2', 'denominacion' => 'TORRE', 'tipo_edificacion' => 'EDIFICIO_DEPARTAMENTOS']);
        $contrato = $this->contratoAprobado(['codigo_contrato' => 'C-1', 'empresa_id' => $empresa->id, 'edificio_id' => $edificio->id, 'fecha_inicio' => today()->subMonth()->toDateString(), 'fecha_fin' => today()->addYear()->toDateString(), 'monto_total' => 1000]);
        $this->postJson('/api/visitas-mantenimiento', ['contrato_id' => $contrato->id, 'fecha_programada' => today()->toDateString(), 'tecnico_id' => $contadora->id])
            ->assertStatus(422)->assertJsonValidationErrors('tecnico_id');
        $this->postJson('/api/visitas-mantenimiento', ['contrato_id' => $contrato->id, 'fecha_programada' => today()->toDateString(), 'tecnico_id' => $tecnico->id])
            ->assertCreated();
    }

    public function test_seeder_crea_un_usuario_por_tecnico_con_su_mismo_nombre(): void
    {
        config(['sofia.cargos_tecnicos' => ['TECNICO']]);
        $this->seed(\Database\Seeders\PermisosSeeder::class);
        $carlos = $this->personal('Carlos', 'TECNICO');
        $demo = $this->personal('Técnico', 'TECNICO', ['apellidos' => 'Demo']);
        $ya = User::create(['name' => 'Demo Técnico', 'username' => 'tecnico.demo', 'email' => 't@x.com', 'password' => 'secret123', 'personal_id' => $demo->id]);
        $this->personal('Gabriela', 'SECRETARIA');

        $this->seed(\Database\Seeders\TecnicosDemoSeeder::class);
        $this->seed(\Database\Seeders\TecnicosDemoSeeder::class); // repetible

        $u = User::where('personal_id', $carlos->id)->sole();
        $this->assertSame(['Carlos Prueba', 'carlos.prueba'], [$u->name, $u->username]);
        $this->assertTrue($u->hasRole('Técnico de campo'));
        $this->assertSame('Técnico Demo', $ya->fresh()->name);
        $this->assertSame(2, User::whereNotNull('personal_id')->count());
    }

    public function test_almacenes_duplicados_se_unen_con_sus_movimientos(): void
    {
        $pais = Pais::create(['nombre' => 'BOLIVIA']);
        $lp = Departamento::create(['nombre' => 'LA PAZ', 'pais_id' => $pais->id]);
        $demo = Almacen::create(['codigo' => 'DEMO-1', 'nombre' => 'ALMACEN CENTRAL (DEMO)', 'tipo_almacen' => 'M']);
        $central = Almacen::create(['codigo' => 'Demo-2', 'nombre' => 'Almacén central', 'tipo_almacen' => 'A', 'regional_id' => $lp->id]);
        $insumo = Insumo::create(['codigo' => 'POX', 'descripcion' => 'Poxilina', 'tipo' => 'MATERIAL']);
        $mov = MovimientoAlmacen::create(['almacen_id' => $demo->id, 'insumo_id' => $insumo->id, 'tipo' => 'INGRESO', 'cantidad' => 5, 'fecha' => '2026-11-01', 'motivo' => 'INICIAL']);

        (require database_path('migrations/2026_11_24_000001_unir_almacenes_duplicados.php'))->up();

        $this->assertSame($central->id, $mov->fresh()->almacen_id);
        $this->assertTrue(Almacen::withTrashed()->find($demo->id)->trashed());
        $this->assertFalse($central->fresh()->trashed());

        // Desde ahora el almacén exige regional.
        $this->ingresar();
        $this->postJson('/api/almacenes', ['codigo' => 'X-1', 'nombre' => 'Otro', 'tipo_almacen' => 'H'])
            ->assertStatus(422)->assertJsonValidationErrors('regional_id');
    }

    public function test_despacho_demo_carga_stock_inicial_aunque_el_demo_ya_exista(): void
    {
        // Simula una base donde el demo ya estaba cargado y los repuestos quedaron sin stock (vinieron de la migración).
        $sinStock = Insumo::create(['codigo' => 'REP-FRN-01', 'descripcion' => 'Zapata de freno', 'tipo' => 'REPUESTO', 'tipo_almacen' => 'R']);
        $edificio = Edificio::create(['codigo_edificio' => 'E-3', 'denominacion' => 'X', 'tipo_edificacion' => 'EDIFICIO_DEPARTAMENTOS']);
        Emergencia::create(['equipo_id' => Equipo::create(['codigo' => 'Q', 'descripcion' => 'q', 'edificio_id' => $edificio->id])->id, 'gravedad' => 'Leve', 'descripcion_fallo' => 'algo (demo)']);

        $this->seed(\Database\Seeders\DespachoDemoSeeder::class);
        $this->seed(\Database\Seeders\DespachoDemoSeeder::class); // no duplica el saldo inicial

        $this->assertSame(4.0, (float) $sinStock->fresh()->stock_actual);
        $this->assertSame(1, MovimientoAlmacen::where('insumo_id', $sinStock->id)->where('motivo', 'INICIAL')->count());
    }
}
