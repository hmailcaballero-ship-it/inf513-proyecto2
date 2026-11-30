<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Recepción automática de respuestas de docentes (Gmail API). Sin credenciales no hace nada.
// Local: `php artisan schedule:work`. Servidor: cron `* * * * * php artisan schedule:run`.
Schedule::command('docentes:revisar-respuestas')
    ->everyFiveMinutes()
    ->withoutOverlapping(10);
