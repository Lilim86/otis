<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 1 – Un solo modelo técnico.
 *
 *  - Cada ascensor pasa a "equipos" (por código; si el código ya existe, solo se vincula). El edificio se busca por
 *    denominación = cliente_edificio. La equivalencia queda en equipos.ascensor_origen_id (columna TEMPORAL).
 *  - Emergencias y órdenes de mantenimiento apuntan al equipo. Las órdenes descuentan insumos del almacén:
 *    cada repuesto usado pasa a insumos (por código; si no existe, se crea como REPUESTO con stock 0).
 *    La equivalencia queda en insumos.repuesto_origen_id (TEMPORAL).
 *  - ascensor_id de emergencias queda nullable; no se borra todavía. Las tablas viejas no se tocan.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Columnas temporales de equivalencia (se quitarán cuando se retiren las tablas viejas).
        Schema::table('equipos', function (Blueprint $table) {
            $table->unsignedBigInteger('ascensor_origen_id')->nullable()->index();
            $table->string('origen_migracion', 10)->nullable(); // CREADO o VINCULADO
        });
        Schema::table('insumos', function (Blueprint $table) {
            $table->unsignedBigInteger('repuesto_origen_id')->nullable()->index();
            $table->string('origen_migracion', 10)->nullable();
        });

        Schema::table('emergencias', function (Blueprint $table) {
            $table->foreignId('equipo_id')->nullable()->constrained('equipos')->nullOnDelete();
            $table->foreignId('visita_id')->nullable()->constrained('visitas_mantenimiento')->nullOnDelete();
            // El despacho sugiere un insumo (los repuestos quedan obsoletos).
            $table->foreignId('insumo_sugerido_id')->nullable()->constrained('insumos')->nullOnDelete();
        });
        Schema::table('emergencias', fn (Blueprint $table) => $table->unsignedBigInteger('ascensor_id')->nullable()->change());

        Schema::table('orden_mantenimientos', function (Blueprint $table) {
            $table->foreignId('equipo_id')->nullable()->constrained('equipos')->nullOnDelete();
            // emergencia_id ya existe (despacho de emergencias).
            $table->foreignId('visita_id')->nullable()->constrained('visitas_mantenimiento')->nullOnDelete();
            $table->foreignId('insumo_id')->nullable()->constrained('insumos')->restrictOnDelete();
            $table->foreignId('almacen_id')->nullable()->constrained('almacenes')->restrictOnDelete();
        });

        $this->migrarAscensores();
        $this->migrarRepuestos();
    }

    private function migrarAscensores(): void
    {
        $ahora = now();

        foreach (DB::table('ascensores')->orderBy('id')->get() as $a) {
            $existente = DB::table('equipos')->where('codigo', $a->codigo)->first();
            $edificio = DB::table('edificios')->whereNull('deleted_at')
                ->whereRaw('UPPER(TRIM(denominacion)) = ?', [mb_strtoupper(trim((string) $a->cliente_edificio))])->first();

            if ($existente) {
                DB::table('equipos')->where('id', $existente->id)->update(['ascensor_origen_id' => $a->id, 'origen_migracion' => 'VINCULADO']);
                $equipoId = $existente->id;
            } else {
                $equipoId = DB::table('equipos')->insertGetId([
                    'codigo' => $a->codigo,
                    'descripcion' => 'Ascensor de pasajeros'.($a->modelo ? " {$a->modelo}" : ''),
                    'edificio_id' => $edificio?->id,
                    'marca' => 'OTIS',
                    'modelo' => $a->modelo,
                    'estado' => $a->estado,
                    'estado_registro' => 'APR',
                    'rotacion' => 'NO_APROBADO',
                    'creado_por' => $a->creado_por,
                    'created_at' => $a->created_at ?? $ahora,
                    'updated_at' => $ahora,
                    'deleted_at' => $a->deleted_at,
                    'ascensor_origen_id' => $a->id,
                    'origen_migracion' => 'CREADO',
                ]);
            }

            // El edificio sin zona toma la del ascensor (la usa el despacho para elegir técnico).
            if ($edificio && ! $edificio->zona_id && $a->zona_id) {
                DB::table('edificios')->where('id', $edificio->id)->update(['zona_id' => $a->zona_id]);
            }

            DB::table('emergencias')->where('ascensor_id', $a->id)->update(['equipo_id' => $equipoId]);
        }

        // Las órdenes guardaban el código del equipo como texto.
        foreach (DB::table('orden_mantenimientos')->whereNull('equipo_id')->get(['id', 'equipo_ascensor']) as $o) {
            $equipo = DB::table('equipos')->where('codigo', trim((string) $o->equipo_ascensor))->value('id');
            if ($equipo) {
                DB::table('orden_mantenimientos')->where('id', $o->id)->update(['equipo_id' => $equipo]);
            }
        }
    }

    private function migrarRepuestos(): void
    {
        $ahora = now();
        $usados = DB::table('orden_mantenimientos')->whereNotNull('repuesto_id')->pluck('repuesto_id')
            ->merge(DB::table('emergencias')->whereNotNull('repuesto_sugerido_id')->pluck('repuesto_sugerido_id'))->unique();

        foreach (DB::table('repuestos')->whereIn('id', $usados)->get() as $r) {
            $insumo = DB::table('insumos')->where('codigo', $r->codigo_parte)->first();
            if ($insumo) {
                DB::table('insumos')->where('id', $insumo->id)->update(['repuesto_origen_id' => $r->id, 'origen_migracion' => 'VINCULADO']);
                $insumoId = $insumo->id;
            } else {
                $insumoId = DB::table('insumos')->insertGetId([
                    'codigo' => $r->codigo_parte,
                    'descripcion' => $r->nombre,
                    'tipo' => 'REPUESTO',
                    'stock_actual' => 0, // el stock real lo da el kárdex del almacén
                    'tipo_almacen' => 'R',
                    'precio_compra_bs' => $r->precio ?? 0,
                    'rotacion' => 'NO_APROBADO',
                    'estado' => true,
                    'estado_registro' => 'APR',
                    'created_at' => $ahora,
                    'updated_at' => $ahora,
                    'repuesto_origen_id' => $r->id,
                    'origen_migracion' => 'CREADO',
                ]);
            }

            DB::table('orden_mantenimientos')->where('repuesto_id', $r->id)->update(['insumo_id' => $insumoId]);
            DB::table('emergencias')->where('repuesto_sugerido_id', $r->id)->update(['insumo_sugerido_id' => $insumoId]);
        }
    }

    public function down(): void
    {
        Schema::table('orden_mantenimientos', function (Blueprint $table) {
            foreach (['equipo_id', 'visita_id', 'insumo_id', 'almacen_id'] as $c) {
                $table->dropConstrainedForeignId($c);
            }
        });
        Schema::table('emergencias', function (Blueprint $table) {
            foreach (['equipo_id', 'visita_id', 'insumo_sugerido_id'] as $c) {
                $table->dropConstrainedForeignId($c);
            }
        });
        // ascensor_id se deja nullable: puede haber emergencias nuevas registradas solo con equipo.

        // Se quitan los equipos e insumos que creó esta migración (si nadie más los usa).
        DB::table('equipos')->where('origen_migracion', 'CREADO')->delete();
        DB::table('insumos')->where('origen_migracion', 'CREADO')->whereNotExists(fn ($q) => $q->from('movimientos_almacen')->whereColumn('movimientos_almacen.insumo_id', 'insumos.id'))->delete();

        Schema::table('insumos', fn (Blueprint $table) => $table->dropColumn(['repuesto_origen_id', 'origen_migracion']));
        Schema::table('equipos', fn (Blueprint $table) => $table->dropColumn(['ascensor_origen_id', 'origen_migracion']));
    }
};
