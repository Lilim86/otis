<?php

namespace App\Console\Commands;

use App\Services\Datos\UnificacionEquiposService;
use Illuminate\Console\Command;

class UnificarEquipos extends Command
{
    protected $signature = 'otis:unificar-equipos {--simular : Solo muestra lo que haría, sin cambiar nada}';

    protected $description = 'Une los equipos copiados de la tabla vieja de ascensores (ASC-…) con el equipo real de su edificio';

    public function handle(UnificacionEquiposService $servicio): int
    {
        $simular = (bool) $this->option('simular');
        $r = $servicio->unificar($simular);

        if ($r['unidos']) {
            $this->info(($simular ? '[simulación] ' : '').count($r['unidos']).' copias unidas a su equipo real:');
            $this->table(['Copia', 'Equipo real', 'Edificio', 'Emergencias', 'Órdenes'], array_map(fn ($f) => [$f['copia'], $f['real'], $f['edificio'], $f['emergencias'], $f['ordenes']], $r['unidos']));
        } else {
            $this->info('No hay copias de ascensores por unir.');
        }

        if ($r['revisar']) {
            $this->warn('Edificios con más de un equipo posible: se tomó el primero. Revísalos:');
            $this->table(['Edificio', 'Copia', 'Elegido', 'Otros equipos'], array_map(fn ($f) => array_values($f), $r['revisar']));
        }

        foreach ($r['sin_real'] as $f) {
            $this->warn("{$f['copia']}: su edificio no tiene otro equipo, se conserva como el equipo real.");
        }

        return self::SUCCESS;
    }
}
