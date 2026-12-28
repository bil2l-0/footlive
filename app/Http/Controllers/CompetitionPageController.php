<?php

namespace App\\Http\\Controllers;

use App\\Models\\Competition;
use Carbon\\Carbon;

class CompetitionPageController extends Controller
{
    public function show(Competition $competition)
    {
        // Match dates are stored in UTC, while the site's calendar day follows Morocco time.
        $now = Carbon::now('UTC');
        $dayStart = Carbon::now('Africa/Casablanca')->startOfDay()->utc();
        $dayEnd = Carbon::now('Africa/Casablanca')->endOfDay()->utc();

        $matchesQuery = $competition->matches()
            ->with(['homeTeam', 'awayTeam']);

        // First show every match scheduled for the current Morocco calendar day.
        $matches = (clone $matchesQuery)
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

        // If there are no matches today, show the nearest upcoming fixtures
        // instead of an empty competition page.
        if ($matches->isEmpty()) {
            $matches = (clone $matchesQuery)
                ->where('starts_at', '>', $now)
                ->where(function ($query) {
                    $query->whereNull('status')
                        ->orWhere('status', '!=', 'finished');
                })
                ->orderBy('starts_at')
                ->limit(30)
                ->get();
        }

        return view('competition-matches', compact(
            'competition',
            'matches'
        ));
    }
}
