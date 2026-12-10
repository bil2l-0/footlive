
<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Import matches automatically
Schedule::command('footlive:import-matches')
    ->everyThirtyMinutes()
    ->withoutOverlapping();

// Check streams every 5 minutes
Schedule::command('footlive:check-streams')
    ->everyFiveMinutes()
    ->withoutOverlapping();
