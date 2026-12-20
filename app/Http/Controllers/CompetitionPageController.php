<?php

namespace App\\Http\\Controllers;

use App\\Models\\Competition;
use Carbon\\Carbon;

class CompetitionPageController extends Controller
{
    public function show(Competition $competition)
    {
        // Match dates are stored in UTC, but the website's match day is Morocco time.
        $dayStart = Carbon::now('Africa/Casablanca')->startOfDay()->utc();
        $dayEnd = Carbon::now('Africa/Casablanca')->endOfDay()->utc();

        $matches = $competition->matches()
            ->with(['homeTeam', 'awayTeam'])
            ->whereBetween('starts_at', [$dayStart, $dayEnd])
            ->where(function ($query) {
                $query->whereNull('status')
                    ->orWhere('status', '!=', 'finished')
                    ->orWhereNull('finished_at')
                    ->orWhere('finished_at', '>=', now()->subMinutes(15));
            })
            ->orderByRaw("
                CASE
                    WHEN status = 'live' THEN 1
                    WHEN status = 'scheduled' THEN 2
                    WHEN status = 'finished' THEN 3
                    ELSE 4
                END
            ")
            ->orderBy('starts_at')
            ->get();

        return view('competition-matches', compact(
            'competition',
            'matches'
        ));
    }
}
