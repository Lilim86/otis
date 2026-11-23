<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Revisión integral – Fase 3: un solo flujo de fallas.
 *  - La emergencia guarda la prioridad del triage (P1..P4), su tiempo objetivo en horas y cuándo se avisó al
 *    supervisor por pasar la mitad de ese tiempo sin técnico.
 *  - Cada visita sabe qué equipo se revisó o falló (obligatorio en las correctivas).
 *  - Datos: las emergencias existentes reciben la prioridad equivalente a su criticidad.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('emergencias', function (Blueprint $table) {
            $table->string('prioridad', 2)->nullable()->index();          // P1, P2, P3, P4
            $table->unsignedSmallInteger('objetivo_horas')->nullable();
            $table->timestamp('alerta_supervisor_en')->nullable();
        });

        Schema::table('visitas_mantenimiento', function (Blueprint $table) {
            $table->foreignId('equipo_id')->nullable()->constrained('equipos')->nullOnDelete();
        });

        $horas = config('sofia.ingenieria.objetivo_horas');
        foreach (['CRITICA' => 'P1', 'ALTA' => 'P2', 'MEDIA' => 'P3', 'BAJA' => 'P4'] as $criticidad => $p) {
            DB::table('emergencias')->whereNull('prioridad')->where('criticidad', $criticidad)
                ->update(['prioridad' => $p, 'objetivo_horas' => $horas[$p] ?? null]);
        }
    }

    public function down(): void
    {
        Schema::table('visitas_mantenimiento', fn (Blueprint $table) => $table->dropConstrainedForeignId('equipo_id'));
        Schema::table('emergencias', fn (Blueprint $table) => $table->dropColumn(['prioridad', 'objetivo_horas', 'alerta_supervisor_en']));
    }
};
