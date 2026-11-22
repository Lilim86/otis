<?php

namespace App\Contracts;

use App\Models\Equipo;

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
     * @param  ?Equipo  $equipo  equipo (ascensor) que falló
     * @param  bool  $personasAtrapadas  si quien reporta marcó que hay gente adentro (fuerza CRITICA)
     *                                   repuesto_id: id del INSUMO (repuesto del almacén) sugerido, o null
     * @return array{criticidad: string, componente: string, repuesto_id: ?int, confianza: float, origen: string}
     */
    public function clasificar(string $descripcion, ?Equipo $equipo, bool $personasAtrapadas = false): array;
}
