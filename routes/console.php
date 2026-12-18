
<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// SportAPI is the primary match-details source; run the quota-aware updater every five minutes.
Schedule::command('footlive:update-statistics')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/footlive-statistics-scheduler.log'));

// Import the complete API-Football fixture list (leagues, cups and continental competitions).
// API-Football date responses are cached, so this does not consume a request every five minutes.
Schedule::command('footlive:import-api-fixtures')
    ->everyFiveMinutes()
    ->withoutOverlapping();

