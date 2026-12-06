<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Copia de seguridad diaria de la base de datos (requiere que el programador de tareas de Windows
// ejecute "php artisan schedule:run" cada minuto, o programar directamente "php artisan respaldo:crear").
Schedule::command('respaldo:crear')
    ->dailyAt(env('RESPALDO_HORA', '23:30'))
    ->withoutOverlapping()
    ->onFailure(fn () => logger()->error('Falló la copia de seguridad diaria de la base de datos.'));
