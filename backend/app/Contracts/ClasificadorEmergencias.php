<?php

namespace App\Contracts;

use App\Models\Equipo;

/**
 * Clasificador ÚNICO de fallas: lo usan Emergencias (Secretaría), la Bandeja y el portal del cliente.
 * La prioridad es la del triage P1..P4 con su tiempo objetivo; la criticidad es la misma escala con otro nombre.
 *
 * Hoy lo implementa ClasificadorPorReglas (triage de PrioridadFallasService + componentes de config/despacho.php).
 * Más adelante lo puede reemplazar un modelo de IA (ClasificadorHttp) sin tocar el resto del sistema:
 * se elige con config('despacho.driver') en AppServiceProvider.
 */
interface ClasificadorEmergencias
{
    /**
     * @param  ?Equipo  $equipo  equipo (ascensor) que falló
     * @param  bool  $personasAtrapadas  si quien reporta marcó que hay gente adentro o es urgente (fuerza P1)
     *                                   repuesto_id: id del INSUMO (repuesto del almacén) sugerido, o null
     * @return array{prioridad: string, objetivo_horas: int, senales: string[], criticidad: string, componente: string, repuesto_id: ?int, confianza: float, origen: string}
     */
    public function clasificar(string $descripcion, ?Equipo $equipo, bool $personasAtrapadas = false): array;
}
