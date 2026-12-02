<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Revisión integral – Fase 7 (rol Técnico y seguridad):
 *  - Visita: checklist por equipo (obs. 47), foto opcional, marca «adelantada por riesgo» y hora del aviso de atraso (obs. 48).
 *    La firma en sitio usa las columnas que ya existen (firma_cliente, firmado_por, firmado_en).
 *  - Emergencia: informe con el que la cierra el técnico cuando no tiene visita (obs. 44) y hora del aviso de atraso (obs. 48).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visitas_mantenimiento', function (Blueprint $table) {
            $table->json('checklist')->nullable()->after('informe');
            $table->string('foto_path')->nullable()->after('checklist');
            $table->boolean('adelantada_por_riesgo')->default(false)->after('prioridad');
            $table->timestamp('alerta_atraso_en')->nullable()->after('adelantada_por_riesgo');
        });
        Schema::table('emergencias', function (Blueprint $table) {
            $table->text('informe_cierre')->nullable()->after('fecha_solucion');
            $table->timestamp('alerta_atraso_en')->nullable()->after('alerta_supervisor_en');
        });

        // Las que ya se adelantaron por riesgo quedaron marcadas en su descripción.
        DB::table('visitas_mantenimiento')->where('descripcion', 'like', '%Adelantada por riesgo%')->update(['adelantada_por_riesgo' => true]);
    }

    public function down(): void
    {
        Schema::table('visitas_mantenimiento', fn (Blueprint $t) => $t->dropColumn(['checklist', 'foto_path', 'adelantada_por_riesgo', 'alerta_atraso_en']));
        Schema::table('emergencias', fn (Blueprint $t) => $t->dropColumn(['informe_cierre', 'alerta_atraso_en']));
    }
};
