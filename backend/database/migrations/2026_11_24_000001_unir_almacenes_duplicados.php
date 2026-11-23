<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Revisión integral – Fase 1 (obs. 57): almacenes con el mismo nombre («Almacen central» y «ALMACEN CENTRAL (DEMO)»)
 * se unen en uno. Se conserva el que tiene regional (o el más antiguo); sus movimientos, compras y órdenes pasan a él
 * y el duplicado queda inactivo y en la papelera. El kárdex no cambia de saldo total: solo cambia de almacén.
 */
return new class extends Migration
{
    private const TABLAS = ['movimientos_almacen', 'compras', 'orden_mantenimientos'];

    public function up(): void
    {
        $grupos = DB::table('almacenes')->whereNull('deleted_at')->orderBy('id')->get()
            ->groupBy(fn ($a) => $this->clave((string) $a->nombre))
            ->filter(fn ($g) => $g->count() > 1);

        foreach ($grupos as $grupo) {
            $queda = $grupo->sortBy(fn ($a) => [$a->regional_id ? 0 : 1, $a->id])->first();
            foreach ($grupo->where('id', '!=', $queda->id) as $duplicado) {
                foreach (self::TABLAS as $tabla) {
                    if (Schema::hasColumn($tabla, 'almacen_id')) {
                        DB::table($tabla)->where('almacen_id', $duplicado->id)->update(['almacen_id' => $queda->id]);
                    }
                }
                DB::table('almacenes')->where('id', $duplicado->id)->update(['estado' => false, 'deleted_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    /** «ALMACEN CENTRAL (DEMO)» y «Almacén central» → ALMACEN CENTRAL. */
    private function clave(string $nombre): string
    {
        $nombre = preg_replace('/\(.*?\)/', '', Str::ascii($nombre));

        return trim(preg_replace('/\s+/', ' ', mb_strtoupper(preg_replace('/[^A-Za-z0-9 ]/', ' ', $nombre))));
    }

    public function down(): void
    {
        // Los movimientos ya no se pueden separar con certeza: la unión no se deshace.
    }
};
