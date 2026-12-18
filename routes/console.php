
<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// API-Football is the single source for match results and match details.
Schedule::command('footlive:update-statistics')
    ->everyMinute()
    ->withoutOverlapping();

// Import the complete API-Football fixture list (leagues, cups and continental competitions).
// API-Football date responses are cached, so this does not consume a request every five minutes.
Schedule::command('footlive:import-api-fixtures')
    ->everyFiveMinutes()
    ->withoutOverlapping();

