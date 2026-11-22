<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Despacho inteligente de emergencias: cada emergencia guarda su criticidad (la confirmada y la sugerida),
 * el componente y el repuesto probables, quién la atiende y los tiempos (asignación, llegada, solución).
 * El personal técnico tiene una zona base y se marca si está disponible. Las órdenes de mantenimiento
 * pueden nacer de una emergencia.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('emergencias', function (Blueprint $table) {
            $table->string('criticidad', 10)->nullable()->index();      // CRITICA, ALTA, MEDIA, BAJA
            $table->string('criticidad_sugerida', 10)->nullable();
            $table->string('componente_sugerido', 30)->nullable();
            $table->foreignId('repuesto_sugerido_id')->nullable()->constrained('repuestos')->nullOnDelete();
            $table->decimal('confianza_sugerencia', 5, 2)->nullable();  // 0 a 100
            $table->string('origen_sugerencia', 10)->nullable();        // REGLAS o MODELO
            $table->boolean('personas_atrapadas')->default(false);
            $table->foreignId('tecnico_id')->nullable()->constrained('personal')->nullOnDelete();
            $table->dateTime('fecha_asignacion')->nullable();
            $table->dateTime('fecha_llegada')->nullable();
            $table->dateTime('fecha_solucion')->nullable();
        });

        Schema::table('orden_mantenimientos', function (Blueprint $table) {
            $table->foreignId('emergencia_id')->nullable()->constrained('emergencias')->nullOnDelete();
        });

        Schema::table('personal', function (Blueprint $table) {
            $table->foreignId('zona_base_id')->nullable()->constrained('zonas')->nullOnDelete();
            $table->boolean('disponible')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('personal', function (Blueprint $table) {
            $table->dropConstrainedForeignId('zona_base_id');
            $table->dropColumn('disponible');
        });

        Schema::table('orden_mantenimientos', fn (Blueprint $table) => $table->dropConstrainedForeignId('emergencia_id'));

        Schema::table('emergencias', function (Blueprint $table) {
            $table->dropConstrainedForeignId('repuesto_sugerido_id');
            $table->dropConstrainedForeignId('tecnico_id');
            $table->dropColumn(['criticidad', 'criticidad_sugerida', 'componente_sugerido', 'confianza_sugerencia', 'origen_sugerencia', 'personas_atrapadas', 'fecha_asignacion', 'fecha_llegada', 'fecha_solucion']);
        });
    }
};
