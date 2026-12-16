
<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// TEMPORARILY DISABLED FOR THE KORALIVE SCRAPER TRIAL.
// Keep both commands and their code in the repository so API-Football
// can be re-enabled quickly if this trial does not provide reliable data.
//
// Schedule::command('footlive:update-statistics')
//     ->everyFiveMinutes()
//     ->withoutOverlapping();
//
// The old PHP/HTTP KoraLive scraper is paused; the Puppeteer GitHub Actions
// workflow is the only KoraLive data writer during this trial.
// Schedule::command('footlive:sync-koralive')
//     ->everyFiveMinutes()
//     ->withoutOverlapping();
