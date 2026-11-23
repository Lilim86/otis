<?php

namespace App\Console\Commands;

use App\Services\EmergenciaService;
use Illuminate\Console\Command;

class EmergenciasAVisitas extends Command
{
    protected $signature = 'otis:emergencias-a-visitas';

    protected $description = 'Crea la visita correctiva de las emergencias que no la tienen y autoasigna las P1/P2 abiertas sin técnico';

    public function handle(EmergenciaService $emergencias): int
    {
        $r = $emergencias->completarPendientes();
        $this->info("Visitas creadas: {$r['visitas']} · P1/P2 asignadas: {$r['asignadas']} · sin contrato vigente: {$r['sin_contrato']}");

        return self::SUCCESS;
    }
}
