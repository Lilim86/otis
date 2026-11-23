<?php

namespace App\Console\Commands;

use App\Services\AlertaEmergenciasService;
use Illuminate\Console\Command;

class AlertarEmergencias extends Command
{
    protected $signature = 'otis:alertar-emergencias {--simular : Solo cuenta las que se avisarían}';

    protected $description = 'Avisa a quienes asignan emergencias cuando una pasó la mitad de su tiempo objetivo sin técnico';

    public function handle(AlertaEmergenciasService $alertas): int
    {
        $n = $alertas->avisar((bool) $this->option('simular'));
        $this->info(($this->option('simular') ? '[simulación] ' : '')."Emergencias sin técnico avisadas: {$n}");

        return self::SUCCESS;
    }
}
