<?php

namespace App\Http\Controllers;

use App\Models\MatchGame;
use App\Services\ApiFootballService;

class MatchPageController extends Controller
{
    private function normalizeSportApiFixture(array $fixture): array\n    {\n        return [\n            'league' => [\n                'name' => $fixture['league_name'] ?? null,\n                'country' => $fixture['league_zone'] ?? null,\n                'round' => $fixture['stage'] ?? null,\n            ],\n            'venue' => [\n                'name' => $fixture['venue'] ?? $fixture['venue_name'] ?? null,\n                'city' => $fixture['venue_city'] ?? null,\n            ],\n            'referee' => $fixture['referee'] ?? null,\n            'score' => [\n                'penalty' => isset($fixture['penalty_home'], $fixture['penalty_away'])\n                    ? ['home' => $fixture['penalty_home'], 'away' => $fixture['penalty_away']] : null,\n            ],\n        ];\n    }\n\n    public function show(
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
