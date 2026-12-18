<?php

namespace App\Http\Controllers;

use App\Models\MatchGame;
use App\Services\ApiFootballService;
use App\Services\SportApiService;

class MatchPageController extends Controller
{
    private function normalizeSportApiFixture(array $fixture): array
    {
        return [
            'league' => [
                'name' => $fixture['league_name'] ?? null,
                'country' => $fixture['league_zone'] ?? null,
                'round' => $fixture['stage'] ?? null,
            ],
            'venue' => [
                'name' => $fixture['venue'] ?? $fixture['venue_name'] ?? null,
                'city' => $fixture['venue_city'] ?? null,
            ],
            'referee' => $fixture['referee'] ?? null,
            'score' => [
                'penalty' => isset($fixture['penalty_home'], $fixture['penalty_away'])
                    ? ['home' => $fixture['penalty_home'], 'away' => $fixture['penalty_away']]
                    : null,
            ],
        ];
    }

    public function show(
        MatchGame $match,
        ApiFootballService $apiFootball,
        SportApiService $sportApi
    ) {
        $match->load(['competition', 'homeTeam', 'awayTeam']);

        $oldData = $match->api_fixture_id
            ? $apiFootball->getCachedFixtureData((int) $match->api_fixture_id)
            : ['statistics' => [], 'lineups' => [], 'events' => [], 'fixture' => []];

        $newData = $match->sportapi_fixture_id
            ? $sportApi->getCachedFixtureData((int) $match->sportapi_fixture_id)
            : ['statistics' => [], 'lineups' => [], 'events' => [], 'fixture' => []];

        // SportAPI is primary per dataset; API-Football fills only missing datasets.
        $apiData = [];
        foreach (['statistics', 'lineups', 'events'] as $dataset) {
            $apiData[$dataset] = !empty($newData[$dataset])
                ? $newData[$dataset]
                : ($oldData[$dataset] ?? []);
        }

        $apiData['fixture'] = !empty($newData['fixture'])
            ? $this->normalizeSportApiFixture($newData['fixture'])
            : ($oldData['fixture'] ?? []);

        return view('match-live', [
            'match' => $match,
            'apiData' => $apiData,
        ]);
    }
}
