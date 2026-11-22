<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cada cobro guarda el respaldo de su forma de pago (comprobante QR, boucher de la transferencia o foto del cheque).
 * Tesorería solo aprueba lo que tiene el respaldo que corresponde. El cliente también dice si pagó por QR o transferencia.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cobranzas', function (Blueprint $table) {
            $table->string('respaldo_path')->nullable();
            $table->string('respaldo_nombre', 200)->nullable();
        });

        Schema::table('pagos_clientes', function (Blueprint $table) {
            $table->string('metodo_pago', 15)->default('TRANSFERENCIA');
        });
    }

    public function down(): void
    {
        Schema::table('pagos_clientes', fn (Blueprint $table) => $table->dropColumn('metodo_pago'));
        Schema::table('cobranzas', fn (Blueprint $table) => $table->dropColumn(['respaldo_path', 'respaldo_nombre']));
    }
};
