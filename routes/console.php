<?php

use App\Console\Commands\ProcessPending;
use App\Console\Commands\SweepUploads;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Šlavėjas (D-027). Vietoje jį kas minutę žadina compose paslauga „scheduler“.
Schedule::command(SweepUploads::class)
    ->cron('*/'.(int) config('ftdsk.upload.sweep_every_minutes').' * * * *')
    ->withoutOverlapping();

// Užstrigusios „processing“ nuotraukos (dingusi užduotis, nepaleisti darbuotojai) pastatomos iš naujo.
Schedule::command(ProcessPending::class)
    ->everyFiveMinutes()
    ->withoutOverlapping();
