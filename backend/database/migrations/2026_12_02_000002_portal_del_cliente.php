<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Revisión integral – Fase 6 (obs. 37): reprogramar una visita exige la fecha nueva. La visita pasa a esa fecha
 * (fecha_programada, que es la que usan el cronograma, «Próximo mantenimiento» y la regla de atrasadas) y la fecha
 * que tenía antes queda guardada aquí.
 * Obs. 40: unidad de consumo del catálogo (kW).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visitas_mantenimiento', function (Blueprint $table) {
            $table->date('fecha_programada_original')->nullable();
        });

        // Obs. 40: el consumo del catálogo es potencia (kW), no «kW/h».
        DB::table('productos_catalogo')->whereNotNull('especificaciones')->get(['id', 'especificaciones'])
            ->filter(fn ($p) => str_contains((string) $p->especificaciones, 'kW/h'))
            ->each(fn ($p) => DB::table('productos_catalogo')->where('id', $p->id)->update(['especificaciones' => str_replace('kW/h', 'kW', (string) $p->especificaciones)]));
    }

    public function down(): void
    {
        Schema::table('visitas_mantenimiento', function (Blueprint $table) {
            $table->dropColumn('fecha_programada_original');
        });
    }
};
