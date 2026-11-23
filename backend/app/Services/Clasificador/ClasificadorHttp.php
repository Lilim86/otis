<?php

namespace App\Services\Clasificador;

use App\Contracts\ClasificadorEmergencias;
use App\Models\Equipo;
use App\Services\Ingenieria\PrioridadFallasService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * ETAPA POSTERIOR: servicio de Deep Learning. Todavía NO se usa.
 *
 * Cuando exista el modelo, bastará con poner DESPACHO_DRIVER=http y DESPACHO_MODELO_URL en el .env.
 * Envía la descripción y los datos del equipo al servicio y espera de vuelta:
 *   { "criticidad": "ALTA", "componente": "PUERTAS", "confianza": 87.5 }
 * Si el servicio no responde, tarda demasiado o devuelve algo inválido, se usa el clasificador por reglas,
 * así el despacho nunca se queda sin sugerencia.
 */
class ClasificadorHttp implements ClasificadorEmergencias
{
    public function __construct(private ClasificadorPorReglas $reglas) {}

    public function clasificar(string $descripcion, ?Equipo $equipo, bool $personasAtrapadas = false): array
    {
        $url = config('despacho.modelo.url');
        if (! $url) {
            return $this->reglas->clasificar($descripcion, $equipo, $personasAtrapadas);
        }

        try {
            $r = Http::timeout(config('despacho.modelo.timeout'))
                ->when(config('despacho.modelo.token'), fn ($h, $token) => $h->withToken($token))
                ->post($url, [
                    'descripcion' => $descripcion,
                    'personas_atrapadas' => $personasAtrapadas,
                    'equipo' => $equipo ? ['id' => $equipo->id, 'codigo' => $equipo->codigo, 'marca' => $equipo->marca, 'modelo' => $equipo->modelo, 'paradas' => $equipo->paradas, 'edificio_id' => $equipo->edificio_id] : null,
                ])->throw()->json();

            // El modelo puede responder la prioridad (P1..P4) o la criticidad: son la misma escala.
            $prioridad = $personasAtrapadas ? 'P1' : ($r['prioridad'] ?? PrioridadFallasService::prioridadDe($r['criticidad'] ?? null));
            $criticidad = PrioridadFallasService::criticidadDe($prioridad);
            $componente = $r['componente'] ?? null;
            if (! array_key_exists((string) $criticidad, config('sofia.criticidades')) || ! array_key_exists((string) $componente, config('sofia.componentes'))) {
                throw new \UnexpectedValueException('Respuesta del modelo con criticidad o componente desconocidos.');
            }

            return [
                'prioridad' => $prioridad,
                'objetivo_horas' => PrioridadFallasService::objetivoHoras($prioridad),
                'senales' => array_values((array) ($r['senales'] ?? [])),
                'criticidad' => $criticidad,
                'componente' => $componente,
                'repuesto_id' => $componente === 'OTRO' ? null : ClasificadorPorReglas::insumoMasUsado($componente),
                'confianza' => round(max(0, min(100, (float) ($r['confianza'] ?? 0))), 2),
                'origen' => 'MODELO',
            ];
        } catch (Throwable $e) {
            Log::warning('Clasificador de emergencias: el modelo falló, se usan las reglas.', ['error' => $e->getMessage()]);

            return $this->reglas->clasificar($descripcion, $equipo, $personasAtrapadas);
        }
    }
}
