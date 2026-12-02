<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\CobradorService;
use Illuminate\Console\Command;

class CobradoresAPersonal extends Command
{
    protected $signature = 'otis:cobradores-a-personal';

    protected $description = 'Registra como Personal (cargo COBRADOR) a los usuarios cobradores que todavía no lo son y los enlaza';

    public function handle(CobradorService $cobradores): int
    {
        $n = User::role('Cobrador')->whereNotNull('persona_id')->whereNull('personal_id')->get()
            ->filter(fn (User $u) => $cobradores->enlazarPersonal($u) !== null)->count();
        $this->info("Cobradores enlazados a su registro de Personal: {$n}");

        return self::SUCCESS;
    }
}
