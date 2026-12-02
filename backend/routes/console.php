<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Cada mañana, avisos a los clientes (visitas próximas y cuotas). Requiere "php artisan schedule:work" o el cron de Laravel.
Schedule::command('avisos:clientes')->dailyAt('08:00')->withoutOverlapping();

// Cada 5 minutos: emergencias que pasaron la mitad de su tiempo objetivo sin técnico (aviso a quien asigna).
Schedule::command('otis:alertar-emergencias')->everyFiveMinutes()->withoutOverlapping();
// Fase 7 (obs. 48): P1/P2 vencidas y visitas adelantadas por riesgo atrasadas → aviso a la supervisión técnica.
Schedule::command('otis:alertar-atrasos')->everyFifteenMinutes()->withoutOverlapping();
