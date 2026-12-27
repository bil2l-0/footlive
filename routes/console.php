<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// KoraFor is the authoritative provider for scores, status, lineups,
// statistics and events. Keep the legacy SportAPI/API-Football updater disabled.
Schedule::command('footlive:update-korafor')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/footlive-korafor-scheduler.log'));


Schedule::command('footlive:backfill-english-player-names')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/footlive-english-player-names.log'));


// Gradually upgrade existing low-resolution team crests using verified fixture data.
// The command respects API-Football's remaining daily quota and skips verified logos.
Schedule::command('footlive:refresh-team-logos --limit=20')
    ->everyThirtyMinutes()
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/footlive-team-logo-refresh.log'));
