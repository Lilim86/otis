<?php

namespace App\Console\Commands;

use App\Services\AtrasosCriticosService;
use Illuminate\Console\Command;

class AlertarAtrasos extends Command
{
    protected $signature = 'otis:alertar-atrasos {--simular : Solo cuenta los que se avisarían}';

    protected $description = 'Avisa a la supervisión técnica de emergencias P1/P2 vencidas y de visitas adelantadas por riesgo que se atrasaron';

    public function handle(AtrasosCriticosService $atrasos): int
    {
        $n = $atrasos->avisar((bool) $this->option('simular'));
        $this->info(($this->option('simular') ? '[simulación] ' : '')."Atrasos críticos avisados: {$n}");

        return self::SUCCESS;
    }
}
