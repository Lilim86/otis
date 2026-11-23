<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Revisión integral – Fase 2: el contrato manda.
 *  - contrato_equipo: qué ascensores cubre cada contrato (obs. 21).
 *  - contratos.intervalo_dias_habiles: frecuencia de visitas del contrato; vacío = la de config (obs. 26).
 *  - Datos: cada contrato existente queda enlazado a sus equipos. Primero por código (C-ING-12 → ING-12-ASC-*); si no hay
 *    coincidencias, los equipos activos del edificio que no sean, por código, de otro contrato del mismo edificio.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contrato_equipo', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contrato_id')->constrained('contratos')->cascadeOnDelete();
            $table->foreignId('equipo_id')->constrained('equipos')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['contrato_id', 'equipo_id']);
        });

        Schema::table('contratos', function (Blueprint $table) {
            $table->unsignedSmallInteger('intervalo_dias_habiles')->nullable();
        });

        $this->enlazarEquipos();
    }

    private function enlazarEquipos(): void
    {
        $contratos = DB::table('contratos')->whereNull('deleted_at')->get(['id', 'codigo_contrato', 'edificio_id']);
        $prefijo = fn ($c) => $c->codigo_contrato ? preg_replace('/^C-/', '', $c->codigo_contrato).'-' : null;

        foreach ($contratos as $c) {
            $equipos = DB::table('equipos')->where('edificio_id', $c->edificio_id)->whereNull('deleted_at')->where('estado_registro', '!=', 'ANL')->get(['id', 'codigo']);
            $propios = $equipos->filter(fn ($e) => $prefijo($c) && str_starts_with($e->codigo, $prefijo($c)));

            if ($propios->isEmpty()) {
                $deOtros = $contratos->where('edificio_id', $c->edificio_id)->where('id', '!=', $c->id)->map($prefijo)->filter()->values();
                $propios = $equipos->reject(fn ($e) => $deOtros->contains(fn ($p) => str_starts_with($e->codigo, $p)));
            }

            foreach ($propios as $e) {
                DB::table('contrato_equipo')->insertOrIgnore(['contrato_id' => $c->id, 'equipo_id' => $e->id, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('contratos', fn (Blueprint $table) => $table->dropColumn('intervalo_dias_habiles'));
        Schema::dropIfExists('contrato_equipo');
    }
};
