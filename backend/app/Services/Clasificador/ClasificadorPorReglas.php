<?php

namespace App\Services\Clasificador;

use App\Contracts\ClasificadorEmergencias;
use App\Models\Ascensor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Clasificador basado en reglas: busca las palabras clave de config/despacho.php en la descripción
 * (en minúsculas y sin tildes).
 *  - Criticidad: gana la más grave que aparezca; sin coincidencias, MEDIA. Personas atrapadas => siempre CRITICA.
 *  - Componente: el que más palabras clave tenga en el texto; sin coincidencias, OTRO.
 *  - Repuesto: el más usado en las órdenes de mantenimiento de emergencias de ese mismo componente.
 *  - Confianza: crece con la cantidad de coincidencias (config('despacho.confianza')).
 */
class ClasificadorPorReglas implements ClasificadorEmergencias
{
    public function clasificar(string $descripcion, ?Ascensor $ascensor, bool $personasAtrapadas = false): array
    {
        $texto = self::normalizar($descripcion);

        [$criticidad, $aciertosCriticidad] = $this->criticidad($texto);
        if ($personasAtrapadas) {
            $criticidad = 'CRITICA';
            $aciertosCriticidad++;
        }
        [$componente, $aciertosComponente] = $this->componente($texto);

        return [
            'criticidad' => $criticidad,
            'componente' => $componente,
            'repuesto_id' => $componente === 'OTRO' ? null : self::repuestoMasUsado($componente),
            'confianza' => $this->confianza($aciertosCriticidad + $aciertosComponente),
            'origen' => 'REGLAS',
        ];
    }

    /** Minúsculas, sin tildes ni signos y con un solo espacio entre palabras. */
    public static function normalizar(string $texto): string
    {
        $texto = Str::lower(Str::ascii($texto));

        return trim(preg_replace('/\s+/', ' ', preg_replace('/[^a-z0-9 ]/', ' ', $texto)));
    }

    /** @return array{0: string, 1: int} criticidad y cuántas palabras clave de ella aparecieron */
    private function criticidad(string $texto): array
    {
        foreach (config('despacho.criticidad') as $nivel => $claves) {
            $aciertos = $this->contar($texto, $claves);
            if ($aciertos > 0) {
                return [$nivel, $aciertos];
            }
        }

        return ['MEDIA', 0];
    }

    /** @return array{0: string, 1: int} componente con más coincidencias (empata el primero de la lista) */
    private function componente(string $texto): array
    {
        $mejor = ['OTRO', 0];
        foreach (config('despacho.componentes') as $componente => $claves) {
            $aciertos = $this->contar($texto, $claves);
            if ($aciertos > $mejor[1]) {
                $mejor = [$componente, $aciertos];
            }
        }

        return $mejor;
    }

    private function contar(string $texto, array $claves): int
    {
        return collect($claves)->filter(fn ($c) => str_contains($texto, self::normalizar($c)))->count();
    }

    private function confianza(int $aciertos): float
    {
        $c = config('despacho.confianza');

        return (float) ($aciertos === 0 ? $c['sin_coincidencias'] : min($c['maxima'], $c['base'] + $aciertos * $c['por_coincidencia']));
    }

    /** Repuesto más usado (por cantidad) en órdenes de mantenimiento de emergencias de ese componente. */
    public static function repuestoMasUsado(string $componente): ?int
    {
        $id = DB::table('orden_mantenimientos as o')
            ->join('emergencias as e', 'e.id', '=', 'o.emergencia_id')
            ->whereNull('o.deleted_at')->whereNotNull('o.repuesto_id')
            ->where('e.componente_sugerido', $componente)
            ->groupBy('o.repuesto_id')
            ->orderByRaw('SUM(CASE WHEN o.cantidad_utilizada > 0 THEN o.cantidad_utilizada ELSE 1 END) DESC')->orderByRaw('COUNT(*) DESC')
            ->value('o.repuesto_id');

        return $id !== null ? (int) $id : null;
    }
}
