
<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Flashscore is the sole source for teams, competitions, kickoff, scores and status.
Schedule::command('footlive:sync-flashscore')
    ->everyFiveMinutes()
    ->withoutOverlapping(10);

// API-Football manager every 5 minutes (events, lineups and statistics only).
Schedule::command('footlive:update-statistics')
    ->everyFiveMinutes()
    ->withoutOverlapping();
