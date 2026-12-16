
<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// API-Football manager every 5 minutes.
Schedule::command('footlive:update-statistics')
    ->everyFiveMinutes()
    ->withoutOverlapping();


// KoraLive live-match details, statistics, events and match officials.
Schedule::command('footlive:sync-koralive')
    ->everyFiveMinutes()
    ->withoutOverlapping();
