<?php

namespace App\Http\Controllers;
use App\Models\Competition;

class CompetitionPageController extends Controller
{
    public function show(Competition $competition)
    {
        $today = now()->toDateString();

        $matches = $competition->matches()
            ->with(['homeTeam', 'awayTeam'])
            ->whereDate('starts_at', $today)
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