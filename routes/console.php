
<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// API-Football is the single source for match results and match details.
Schedule::command('footlive:update-statistics')
    ->everyFiveMinutes()
    ->withoutOverlapping();

