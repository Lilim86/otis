<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Revisión integral – Fase 4: dinero coherente.
 *  - nro_recibo pasa a ser el correlativo único del sistema (se asigna al aprobar la cobranza);
 *    el número del talonario físico del cobrador se guarda aparte, como referencia opcional (obs. 33).
 *  - Toda cobranza dice su forma de pago: a las viejas sin método se les deduce del depósito (obs. 32).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cobranzas', function (Blueprint $table) {
            $table->string('nro_talonario', 40)->nullable();
        });

        // Lo que el cobrador escribió como «nro. de recibo» era el de su talonario: pasa a la referencia.
        DB::table('cobranzas')->whereNotNull('nro_recibo')->whereNotNull('situacion_tesoreria')
            ->update(['nro_talonario' => DB::raw('nro_recibo'), 'nro_recibo' => null]);

        // Recibos de la oficina con un número que no es del correlativo (texto libre): también a la referencia.
        DB::table('cobranzas')->whereNotNull('nro_recibo')->whereNull('situacion_tesoreria')->orderBy('id')->get(['id', 'nro_recibo'])
            ->reject(fn ($c) => ctype_digit((string) $c->nro_recibo))
            ->each(fn ($c) => DB::table('cobranzas')->where('id', $c->id)->update(['nro_talonario' => mb_substr($c->nro_recibo, 0, 40), 'nro_recibo' => null]));

        // Números repetidos del correlativo: se queda el más antiguo; el resto se renumera al aprobar o con otis:numerar-recibos.
        DB::table('cobranzas')->whereNotNull('nro_recibo')->orderBy('id')->get(['id', 'nro_recibo'])
            ->groupBy(fn ($c) => (int) $c->nro_recibo)->each(fn ($grupo) => $grupo->skip(1)
                ->each(fn ($c) => DB::table('cobranzas')->where('id', $c->id)->update(['nro_talonario' => $c->nro_recibo, 'nro_recibo' => null])));

        DB::table('cobranzas')->whereNotNull('nro_recibo')->orderBy('id')->get(['id', 'nro_recibo'])
            ->each(fn ($c) => DB::table('cobranzas')->where('id', $c->id)->update(['nro_recibo' => str_pad((string) (int) $c->nro_recibo, 8, '0', STR_PAD_LEFT)]));

        Schema::table('cobranzas', function (Blueprint $table) {
            $table->unique('nro_recibo');
        });

        // Forma de pago de las cobranzas viejas: con cuenta o número de operación fue transferencia; si no, efectivo.
        DB::table('cobranzas')->whereNull('metodo_pago')->where(fn ($q) => $q->whereNotNull('comprobante_deposito')->orWhereNotNull('cuenta_bancaria_id'))
            ->update(['metodo_pago' => 'TRANSFERENCIA']);
        DB::table('cobranzas')->whereNull('metodo_pago')->whereNotNull('nro_cheque')->update(['metodo_pago' => 'CHEQUE']);
        DB::table('cobranzas')->whereNull('metodo_pago')->update(['metodo_pago' => 'EFECTIVO']);
    }

    public function down(): void
    {
        Schema::table('cobranzas', function (Blueprint $table) {
            $table->dropUnique(['nro_recibo']);
        });

        DB::table('cobranzas')->whereNull('nro_recibo')->whereNotNull('nro_talonario')->update(['nro_recibo' => DB::raw('nro_talonario')]);

        Schema::table('cobranzas', function (Blueprint $table) {
            $table->dropColumn('nro_talonario');
        });
    }
};
