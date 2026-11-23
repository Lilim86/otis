<?php

namespace App\Services\Datos;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Une las copias de equipos que salieron de la tabla vieja «ascensores» (equipos.origen_migracion = CREADO,
 * códigos ASC-…) con el equipo real de su edificio. Emergencias, órdenes, visitas e insumos del equipo pasan
 * al equipo real; la copia queda dada de baja (ANL, inactiva y en la papelera) con origen_migracion = UNIFICADO.
 *
 * Equipo real = otro equipo del mismo edificio que no sea copia ni esté anulado; si hay varios, el primero
 * (aprobados antes, luego el de menor id) y el caso se informa para revisarlo. Es repetible.
 */
class UnificacionEquiposService
{
    /** @return array{unidos: array<int, array>, sin_real: array<int, array>, revisar: array<int, array>} */
    public function unificar(bool $simular = false): array
    {
        $resultado = ['unidos' => [], 'sin_real' => [], 'revisar' => []];

        $copias = DB::table('equipos')->where('origen_migracion', 'CREADO')->whereNull('deleted_at')->orderBy('id')->get();

        foreach ($copias as $copia) {
            $candidatos = $this->candidatos($copia);
            if ($candidatos->isEmpty()) {
                $resultado['sin_real'][] = ['copia' => $copia->codigo, 'edificio_id' => $copia->edificio_id];

                continue;
            }

            $real = $candidatos->first();
            $fila = ['copia' => $copia->codigo, 'real' => $real->codigo, 'edificio' => $this->edificio($copia->edificio_id)] + $this->contar($copia->id);
            $resultado['unidos'][] = $fila;
            if ($candidatos->count() > 1) {
                $resultado['revisar'][] = ['edificio' => $fila['edificio'], 'copia' => $copia->codigo, 'elegido' => $real->codigo, 'otros' => $candidatos->slice(1)->pluck('codigo')->implode(', ')];
            }

            if (! $simular) {
                DB::transaction(fn () => $this->mover($copia, $real));
            }
        }

        return $resultado;
    }

    private function candidatos(object $copia): Collection
    {
        if (! $copia->edificio_id) {
            return collect();
        }

        return DB::table('equipos')->where('edificio_id', $copia->edificio_id)->where('id', '!=', $copia->id)->whereNull('deleted_at')
            ->where(fn ($q) => $q->whereNull('origen_migracion')->orWhere('origen_migracion', 'VINCULADO'))
            ->where('estado_registro', '!=', 'ANL')
            ->orderByRaw("CASE WHEN estado_registro = 'APR' THEN 0 ELSE 1 END")->orderBy('id')
            ->get(['id', 'codigo', 'modelo', 'ascensor_origen_id', 'estado_registro']);
    }

    private function mover(object $copia, object $real): void
    {
        DB::table('emergencias')->where('equipo_id', $copia->id)->update(['equipo_id' => $real->id]);
        DB::table('orden_mantenimientos')->where('equipo_id', $copia->id)->update(['equipo_id' => $real->id, 'equipo_ascensor' => $real->codigo]);
        // Las órdenes viejas que solo guardaban el código como texto.
        DB::table('orden_mantenimientos')->whereNull('equipo_id')->where('equipo_ascensor', $copia->codigo)->update(['equipo_id' => $real->id, 'equipo_ascensor' => $real->codigo]);
        if (Schema::hasColumn('visitas_mantenimiento', 'equipo_id')) {
            DB::table('visitas_mantenimiento')->where('equipo_id', $copia->id)->update(['equipo_id' => $real->id]);
        }

        // Insumos del equipo (único por equipo + insumo): si el real ya lo tiene, se queda con el suyo.
        foreach (DB::table('equipo_insumos')->where('equipo_id', $copia->id)->get() as $fila) {
            $existe = DB::table('equipo_insumos')->where('equipo_id', $real->id)->where('insumo_id', $fila->insumo_id)->exists();
            $existe
                ? DB::table('equipo_insumos')->where('id', $fila->id)->delete()
                : DB::table('equipo_insumos')->where('id', $fila->id)->update(['equipo_id' => $real->id]);
        }

        // El equipo real hereda la equivalencia con el ascensor viejo (y el modelo si no lo tenía).
        DB::table('equipos')->where('id', $real->id)->update(array_filter([
            'ascensor_origen_id' => $real->ascensor_origen_id ?? $copia->ascensor_origen_id,
            'origen_migracion' => 'VINCULADO',
            'modelo' => $real->modelo ?: $copia->modelo,
            'updated_at' => now(),
        ], fn ($v) => $v !== null));

        DB::table('equipos')->where('id', $copia->id)->update([
            'estado' => false, 'estado_registro' => 'ANL', 'origen_migracion' => 'UNIFICADO', 'deleted_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function contar(int $equipoId): array
    {
        return [
            'emergencias' => DB::table('emergencias')->where('equipo_id', $equipoId)->count(),
            'ordenes' => DB::table('orden_mantenimientos')->where('equipo_id', $equipoId)->count(),
        ];
    }

    private function edificio(?int $id): ?string
    {
        return $id ? DB::table('edificios')->where('id', $id)->value('denominacion') : null;
    }
}
