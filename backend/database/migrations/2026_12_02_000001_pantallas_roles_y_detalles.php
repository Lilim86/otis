<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Revisión integral – Fase 5: pantallas, roles y detalles.
 *  - Obs. 55: solo las herramientas se prestan. Los «préstamos» de material o repuesto ya registrados eran consumos
 *    (p. ej. la Poxilina demo): pasan a CONSUMO (la salida del stock ya estaba hecha, no cambia); una «devolución»
 *    de algo que no es herramienta pasa a AJUSTE.
 *  - Obs. 60: el tipo de persona TECNICO nadie lo usaba; si quedara alguna, pasa a PERSONAL.
 */
return new class extends Migration
{
    public function up(): void
    {
        $noHerramientas = DB::table('insumos')->where('tipo', '!=', 'HERRAMIENTA')->pluck('id');

        DB::table('movimientos_almacen')->where('motivo', 'PRESTAMO')->whereIn('insumo_id', $noHerramientas)->update(['motivo' => 'CONSUMO']);
        DB::table('movimientos_almacen')->where('motivo', 'DEVOLUCION')->whereIn('insumo_id', $noHerramientas)->update(['motivo' => 'AJUSTE']);

        DB::table('personas')->where('tipo_persona', 'TECNICO')->update(['tipo_persona' => 'PERSONAL']);
    }

    public function down(): void
    {
        // Correcciones de datos: no se deshacen.
    }
};
