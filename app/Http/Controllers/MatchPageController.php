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

    private function mergeStatistics(array $primary, array $fallback): array
    {
        $merged = [];
        for ($i = 0; $i < 2; $i++) {
            $new = $primary[$i] ?? [];
            $old = $fallback[$i] ?? [];
            $rows = [];
            foreach (($old['statistics'] ?? []) as $row) {
                $type = (string) ($row['type'] ?? '');
                if ($type !== '') $rows[$type] = $row;
            }
            foreach (($new['statistics'] ?? []) as $row) {
                $type = (string) ($row['type'] ?? '');
                if ($type !== '') $rows[$type] = $row;
            }
            $merged[] = [
                'team' => $new['team'] ?? ($old['team'] ?? []),
                'statistics' => array_values($rows),
            ];
        }
        return $merged;
    }

    private function mergeEvents(array $primary, array $fallback): array
    {
        $merged = array_values($primary);
        $seen = [];
        $fingerprint = static function (array $event): string {
            return implode('|', [
                (string) data_get($event, 'time.elapsed', ''),
                strtolower((string) data_get($event, 'type', '')),
                strtolower(trim((string) data_get($event, 'team.name', ''))),
                strtolower(trim((string) data_get($event, 'player.name', ''))),
            ]);
        };
        foreach ($merged as $event) $seen[$fingerprint($event)] = true;
        foreach ($fallback as $event) {
            $key = $fingerprint($event);
            if (!isset($seen[$key])) {
                $merged[] = $event;
                $seen[$key] = true;
            }
        }
        usort($merged, static fn ($a, $b) =>
            ((int) data_get($a, 'time.elapsed', 0) * 1000 + (int) data_get($a, 'time.extra', 0))
            <=>
            ((int) data_get($b, 'time.elapsed', 0) * 1000 + (int) data_get($b, 'time.extra', 0))
        );
        return $merged;
    }

    private function mergeLineups(array $primary, array $fallback): array
    {
        $merged = $primary;
        for ($i = 0; $i < 2; $i++) {
            if (empty($merged[$i]['startXI']) && !empty($fallback[$i]['startXI'])) {
                $merged[$i] = $fallback[$i];
            } elseif (!empty($merged[$i]) && empty($merged[$i]['substitutes']) && !empty($fallback[$i]['substitutes'])) {
                $merged[$i]['substitutes'] = $fallback[$i]['substitutes'];
            }
        }
        return $merged;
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
        $apiData['statistics'] = !empty($newData['statistics'])
            ? $this->mergeStatistics($newData['statistics'], $oldData['statistics'] ?? [])
            : ($oldData['statistics'] ?? []);

        $apiData['lineups'] = !empty($newData['lineups'])
            ? $this->mergeLineups($newData['lineups'], $oldData['lineups'] ?? [])
            : ($oldData['lineups'] ?? []);

        $apiData['events'] = !empty($newData['events'])
            ? $this->mergeEvents($newData['events'], $oldData['events'] ?? [])
            : ($oldData['events'] ?? []);

        $apiData['fixture'] = !empty($newData['fixture'])
            ? $this->normalizeSportApiFixture($newData['fixture'])
            : ($oldData['fixture'] ?? []);

        return view('match-live', [
            'match' => $match,
            'apiData' => $apiData,
        ]);
    }
}
