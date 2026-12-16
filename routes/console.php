
<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// API-Football updater re-enabled after KoraLive was blocked by the
// source site's Cloudflare verification and FootLive host DNS failure.
Schedule::command('footlive:update-statistics')
    ->everyFiveMinutes()
    ->withoutOverlapping();

// Keep the old PHP KoraLive scraper paused; it also cannot bypass the
// source site's verification. Its code remains available for later testing.
// Schedule::command('footlive:sync-koralive')
//     ->everyFiveMinutes()
//     ->withoutOverlapping();
