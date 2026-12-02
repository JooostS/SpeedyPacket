<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Verkeersmeldingen voor de koerier (TO 6.2); een lopende import wordt niet dubbel gestart
Schedule::command('traffic:import')->everyFiveMinutes()->withoutOverlapping();
