
<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Flashscore synchronization disabled: keep the existing FootLive data sources
// and avoid overwriting team logos, match scores, or statuses.

// API-Football manager every 5 minutes (events, lineups and statistics only).
Schedule::command('footlive:update-statistics')
    ->everyFiveMinutes()
    ->withoutOverlapping();
