<?php

namespace App\Services\Clasificador;

use App\Contracts\ClasificadorEmergencias;
use App\Models\Equipo;
use App\Services\Ingenieria\PrioridadFallasService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Clasificador basado en reglas.
 *  - Prioridad P1..P4 y tiempo objetivo: el triage único (PrioridadFallasService). Personas atrapadas => P1.
 *    La criticidad es la misma escala (P1 = CRITICA … P4 = BAJA).
 *  - Componente: el que más palabras clave de config/despacho.php tenga en el texto; sin coincidencias, OTRO.
 *  - Repuesto: el insumo más usado en las órdenes de mantenimiento de emergencias de ese mismo componente.
 *  - Confianza: crece con la cantidad de coincidencias (config('despacho.confianza')).
 */
class ClasificadorPorReglas implements ClasificadorEmergencias
{
    public function __construct(private PrioridadFallasService $triage) {}

    public function clasificar(string $descripcion, ?Equipo $equipo, bool $personasAtrapadas = false): array
    {
        $texto = self::normalizar($descripcion);

        $clase = $this->triage->clasificar($descripcion.($personasAtrapadas ? ' (personas atrapadas)' : ''), $personasAtrapadas);
        if ($personasAtrapadas) {
            $clase['prioridad'] = 'P1';
            $clase['objetivo_horas'] = PrioridadFallasService::objetivoHoras('P1');
        }
        [$componente, $aciertosComponente] = $this->componente($texto);

        return [
            'prioridad' => $clase['prioridad'],
            'objetivo_horas' => $clase['objetivo_horas'],
            'senales' => $clase['palabras'],
            'criticidad' => PrioridadFallasService::criticidadDe($clase['prioridad']),
            'componente' => $componente,
            'repuesto_id' => $componente === 'OTRO' ? null : self::insumoMasUsado($componente),
            'confianza' => $this->confianza(count($clase['palabras']) + $aciertosComponente),
            'origen' => 'REGLAS',
        ];
    }

    /** Minúsculas, sin tildes ni signos y con un solo espacio entre palabras. */
    public static function normalizar(string $texto): string
    {
        $texto = Str::lower(Str::ascii($texto));

        return trim(preg_replace('/\s+/', ' ', preg_replace('/[^a-z0-9 ]/', ' ', $texto)));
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

    /** Insumo más usado (por cantidad) en órdenes de mantenimiento de emergencias de ese componente. */
    public static function insumoMasUsado(string $componente): ?int
    {
        $id = DB::table('orden_mantenimientos as o')
            ->join('emergencias as e', 'e.id', '=', 'o.emergencia_id')
            ->whereNull('o.deleted_at')->whereNotNull('o.insumo_id')
            ->where('e.componente_sugerido', $componente)
            ->groupBy('o.insumo_id')
            ->orderByRaw('SUM(CASE WHEN o.cantidad_utilizada > 0 THEN o.cantidad_utilizada ELSE 1 END) DESC')->orderByRaw('COUNT(*) DESC')
            ->value('o.insumo_id');

        return $id !== null ? (int) $id : null;
    }
}
