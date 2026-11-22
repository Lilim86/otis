<?php

namespace App\Contracts;

use App\Models\Ascensor;

/**
 * Clasifica una emergencia a partir de lo que reportó el cliente.
 *
 * Hoy lo implementa ClasificadorPorReglas (palabras clave de config/despacho.php). En una etapa posterior lo
 * reemplazará un modelo de Deep Learning (ClasificadorHttp) sin tocar el resto del sistema: se elige con
 * config('despacho.driver') en AppServiceProvider.
 */
interface ClasificadorEmergencias
{
    /**
     * @param  bool  $personasAtrapadas  si quien reporta marcó que hay gente adentro (fuerza CRITICA)
     * @return array{criticidad: string, componente: string, repuesto_id: ?int, confianza: float, origen: string}
     */
    public function clasificar(string $descripcion, ?Ascensor $ascensor, bool $personasAtrapadas = false): array;
}
