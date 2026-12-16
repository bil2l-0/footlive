<?php

namespace App\Http\Controllers;

use App\Models\MatchGame;
use App\Services\ApiFootballService;

class MatchPageController extends Controller
{
    public function show(
        MatchGame $match,
        ApiFootballService $apiFootball
    ) {
        $match->load([
            'competition',
            'homeTeam',
            'awayTeam',
        ]);

        $apiData = [
            'statistics' => [],
            'lineups' => [],
            'events' => [],
        ];

        if ($match->api_fixture_id) {
            // Read cached API data; opening the page does not consume API requests.
            $apiData = $apiFootball->getCachedFixtureData(
                (int) $match->api_fixture_id
            );
        }

        return view('match-live', [
            'match' => $match,
            'apiData' => $apiData,
        ]);
    }
}
