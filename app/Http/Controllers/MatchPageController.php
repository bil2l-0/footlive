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
                'name' => $fixture['venue'] ?? $fixture['venue_name'] ?? $fixture['home_stadium'] ?? null,
                'city' => $fixture['venue_city'] ?? $fixture['home_city'] ?? null,
            ],
            'referee' => $fixture['referee'] ?? null,
            'score' => [
                'penalty' => isset($fixture['penalty_home'], $fixture['penalty_away'])
                    ? ['home' => $fixture['penalty_home'], 'away' => $fixture['penalty_away']]
                    : null,
            ],
        ];
    }

    private function mergeAvailableData(array $fallback, array $primary): array
    {
        foreach ($primary as $key => $value) {
            if (is_array($value)) {
                $fallback[$key] = $this->mergeAvailableData(
                    is_array($fallback[$key] ?? null) ? $fallback[$key] : [],
                    $value
                );
            } elseif ($value !== null && $value !== '') {
                $fallback[$key] = $value;
            }
        }
        return $fallback;
    }

    private function mergeStatistics(array $primary, array $fallback): array
    {
        $merged = [];
        for ($i = 0; $i < 2; $i++) {
            $new = $primary[$i] ?? [];
            $newName = mb_strtolower(trim((string) data_get($new, 'team.name', '')));
            $old = collect($fallback)->first(function ($candidate) use ($newName) {
                $oldName = mb_strtolower(trim((string) data_get($candidate, 'team.name', '')));
                return $newName !== '' && $oldName === $newName;
            }) ?? ($fallback[$i] ?? []);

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
                continue;
            }

            // If SportAPI identifies a substitution but omits the incoming player,
            // enrich that exact event from API-Football without duplicating it.
            if (($event['type'] ?? '') === 'subst') {
                foreach ($merged as &$existing) {
                    if ($fingerprint($existing) !== $key) continue;
                    if (empty(data_get($existing, 'assist.name')) && !empty(data_get($event, 'assist.name'))) {
                        $existing['assist']['name'] = data_get($event, 'assist.name');
                    }
                    break;
                }
                unset($existing);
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
            $newName = mb_strtolower(trim((string) data_get($merged[$i] ?? [], 'team.name', '')));
            $oldLineup = collect($fallback)->first(function ($candidate) use ($newName) {
                $oldName = mb_strtolower(trim((string) data_get($candidate, 'team.name', '')));
                return $newName !== '' && $oldName === $newName;
            }) ?? ($fallback[$i] ?? []);

            if (empty($merged[$i]['startXI']) && !empty($oldLineup['startXI'])) {
                $merged[$i] = $oldLineup;
                continue;
            }

            foreach (['startXI', 'substitutes'] as $group) {
                $oldPlayers = collect($oldLineup[$group] ?? [])->pluck('player')->filter();
                foreach (($merged[$i][$group] ?? []) as $index => $entry) {
                    $player = $entry['player'] ?? [];
                    $name = mb_strtolower(trim((string) ($player['name'] ?? '')));
                    $oldPlayer = $oldPlayers->first(fn ($candidate) =>
                        mb_strtolower(trim((string) ($candidate['name'] ?? ''))) === $name
                    );
                    if ($oldPlayer) {
                        $merged[$i][$group][$index]['player'] = array_replace($oldPlayer, $player);
                    }
                }
            }

            if (empty($merged[$i]['substitutes']) && !empty($oldLineup['substitutes'])) {
                $merged[$i]['substitutes'] = $oldLineup['substitutes'];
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

        $apiData['fixture'] = $this->mergeAvailableData(
            $oldData['fixture'] ?? [],
            !empty($newData['fixture']) ? $this->normalizeSportApiFixture($newData['fixture']) : []
        );

        return view('match-live', [
            'match' => $match,
            'apiData' => $apiData,
        ]);
    }
}
