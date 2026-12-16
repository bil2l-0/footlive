<?php

namespace App\Http\Controllers;

use App\Models\MatchGame;

class MatchPageController extends Controller
{
    public function show(MatchGame $match)
    {
        $match->load([
            'competition',
            'homeTeam',
            'awayTeam',
        ]);

        // API-Football is intentionally paused during the KoraLive trial.
        // Match details are read only from the KoraLive data stored on the match.
        $apiData = [
            'statistics' => [],
            'lineups' => [],
            'events' => [],
        ];

        return view('match-live', [
            'match' => $match,
            'apiData' => $apiData,
        ]);
    }
}
