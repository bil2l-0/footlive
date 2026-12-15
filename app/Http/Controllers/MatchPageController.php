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
            // قراءة Cache فقط؛ زيارة الصفحة لا تستهلك API Requests.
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

