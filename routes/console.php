
<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Import matches every 30 minutes
Schedule::command('footlive:import-matches')
    ->everyThirtyMinutes()
    ->withoutOverlapping();

// Check streams every 5 minutes
Schedule::command('footlive:check-streams')
    ->everyFiveMinutes()
    ->withoutOverlapping();

// Smart API-Football statistics manager
Schedule::command('footlive:update-statistics')
    ->everyFifteenMinutes()
    ->withoutOverlapping();
