<?php

namespace Tests\Feature\Api;

use App\Models\Ascensor;
use App\Models\Departamento;
use App\Models\Edificio;
use App\Models\Emergencia;
use App\Models\Equipo;
use App\Models\Insumo;
use App\Models\Municipio;
use App\Models\OrdenMantenimiento;
use App\Models\Pais;
use App\Models\Provincia;
use App\Models\Repuesto;
use App\Models\Zona;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Fase 1: la migración de datos que pasa ascensores a equipos y repuestos a insumos. */
class UnificarModeloTecnicoTest extends TestCase
{
    use RefreshDatabase;

    /** Corre los pasos de datos de la migración sobre lo que haya en la base (las columnas ya existen). */
    private function migrarDatos(): void
    {
        $migracion = require database_path('migrations/2026_11_23_000001_unificar_modelo_tecnico.php');
        foreach (['migrarAscensores', 'migrarRepuestos'] as $paso) {
            (fn () => $this->{$paso}())->call($migracion);
        }
    }

    public function test_ascensores_pasan_a_equipos_y_repuestos_a_insumos(): void
    {
        $pais = Pais::create(['nombre' => 'BOLIVIA']);
        $municipio = Municipio::create(['nombre' => 'LA PAZ', 'provincia_id' => Provincia::create(['nombre' => 'MURILLO', 'departamento_id' => Departamento::create(['nombre' => 'LA PAZ', 'pais_id' => $pais->id])->id])->id]);
        $zona = Zona::create(['nombre' => 'SOPOCACHI', 'municipio_id' => $municipio->id]);
        $edificio = Edificio::create(['codigo_edificio' => 'ING-02', 'denominacion' => 'TORRE GIRASOLES', 'tipo_edificacion' => 'EDIFICIO_DEPARTAMENTOS']);

        // Uno nuevo (su edificio existe, con otra capitalización) y otro cuyo código ya era un equipo.
        $nuevo = Ascensor::create(['codigo' => 'ASC-100', 'cliente_edificio' => ' Torre Girasoles ', 'zona_id' => $zona->id, 'modelo' => 'Gen2']);
        $sinEdificio = Ascensor::create(['codigo' => 'ASC-200', 'cliente_edificio' => 'EDIFICIO QUE NO EXISTE', 'zona_id' => $zona->id]);
        $yaExistia = Equipo::create(['codigo' => 'ASC-300', 'descripcion' => 'Ascensor ya cargado', 'edificio_id' => $edificio->id]);
        $vinculado = Ascensor::create(['codigo' => 'ASC-300', 'cliente_edificio' => 'TORRE GIRASOLES', 'zona_id' => $zona->id]);

        $e1 = Emergencia::create(['ascensor_id' => $nuevo->id, 'gravedad' => 'Leve', 'descripcion_fallo' => 'x']);
        $e2 = Emergencia::create(['ascensor_id' => $vinculado->id, 'gravedad' => 'Leve', 'descripcion_fallo' => 'y']);

        $cable = Repuesto::create(['codigo_parte' => 'REP-CAB', 'nombre' => 'Cable de tracción', 'stock' => 7, 'precio' => 120, 'ubicacion_almacen' => 'A1']);
        $insumoPrevio = Insumo::create(['codigo' => 'REP-PTA', 'descripcion' => 'Rodillo de puerta', 'tipo' => 'REPUESTO']);
        $rodillo = Repuesto::create(['codigo_parte' => 'REP-PTA', 'nombre' => 'Rodillo', 'stock' => 2, 'precio' => 50, 'ubicacion_almacen' => 'A2']);
        $sinUso = Repuesto::create(['codigo_parte' => 'REP-NADA', 'nombre' => 'Nunca usado', 'stock' => 1, 'precio' => 1, 'ubicacion_almacen' => 'A3']);
        $o1 = OrdenMantenimiento::create(['codigo_orden' => 'OM-1', 'equipo_ascensor' => 'ASC-100', 'fecha_programada' => '2026-10-01', 'descripcion_trabajo' => 'x', 'repuesto_id' => $cable->id, 'cantidad_utilizada' => 2]);
        $o2 = OrdenMantenimiento::create(['codigo_orden' => 'OM-2', 'equipo_ascensor' => 'ASC-300', 'fecha_programada' => '2026-10-01', 'descripcion_trabajo' => 'y', 'repuesto_id' => $rodillo->id, 'cantidad_utilizada' => 1]);

        $this->migrarDatos();

        $equipoNuevo = Equipo::where('codigo', 'ASC-100')->sole();
        $this->assertSame([$edificio->id, 'Gen2', 'APR'], [$equipoNuevo->edificio_id, $equipoNuevo->modelo, $equipoNuevo->estado_registro]);
        $this->assertNull(Equipo::where('codigo', 'ASC-200')->sole()->edificio_id);
        $this->assertSame(1, Equipo::where('codigo', 'ASC-300')->count()); // no se duplica: se vincula
        $this->assertSame([$nuevo->id, 'CREADO'], [(int) $equipoNuevo->ascensor_origen_id, $equipoNuevo->origen_migracion]);
        $this->assertSame('VINCULADO', $yaExistia->fresh()->origen_migracion);
        // El edificio sin zona toma la del ascensor.
        $this->assertSame($zona->id, $edificio->fresh()->zona_id);

        $this->assertSame([$equipoNuevo->id, $yaExistia->id], [$e1->fresh()->equipo_id, $e2->fresh()->equipo_id]);
        $this->assertSame([$equipoNuevo->id, $yaExistia->id], [$o1->fresh()->equipo_id, $o2->fresh()->equipo_id]);

        // El repuesto usado sin insumo se crea como REPUESTO con stock 0; el que ya existía solo se vincula.
        $insumoCable = Insumo::where('codigo', 'REP-CAB')->sole();
        $this->assertSame(['REPUESTO', 0.0, 'CREADO'], [$insumoCable->tipo, (float) $insumoCable->stock_actual, $insumoCable->origen_migracion]);
        $this->assertSame([$insumoCable->id, $insumoPrevio->id], [$o1->fresh()->insumo_id, $o2->fresh()->insumo_id]);
        $this->assertFalse(Insumo::where('codigo', 'REP-NADA')->exists());
        // Las tablas viejas quedan intactas.
        $this->assertSame([3, 3], [Ascensor::count(), Repuesto::count()]);
        $this->assertSame(1, $sinUso->fresh()->stock);
    }
}
