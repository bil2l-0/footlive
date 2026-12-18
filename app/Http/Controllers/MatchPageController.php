<?php

namespace App\Http\Controllers;

use App\Models\MatchGame;
use App\Services\ApiFootballService;
use App\Services\SportApiService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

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
        $merged = array_values($primary);
        $fallback = array_values($fallback);
        $usedFallback = [];

        $normalize = static function ($name): string {
            $name = mb_strtolower(trim((string) $name));
            $name = \Illuminate\Support\Str::ascii($name);
            return preg_replace('/[^a-z0-9]/', '', $name) ?? '';
        };

        for ($i = 0; $i < 2; $i++) {
            $newName = $normalize(data_get($merged[$i] ?? [], 'team.name', ''));
            $oldIndex = null;

            foreach ($fallback as $index => $candidate) {
                if (isset($usedFallback[$index])) continue;
                $oldName = $normalize(data_get($candidate, 'team.name', ''));
                if ($newName !== '' && $oldName === $newName) {
                    $oldIndex = $index;
                    break;
                }
            }

            // Positional fallback is allowed only for an unused fallback entry.
            if ($oldIndex === null && isset($fallback[$i]) && !isset($usedFallback[$i])) {
                $oldIndex = $i;
            }
            $oldLineup = $oldIndex !== null ? $fallback[$oldIndex] : [];
            if ($oldIndex !== null) $usedFallback[$oldIndex] = true;

            if (empty($merged[$i]['startXI']) && !empty($oldLineup['startXI'])) {
                $merged[$i] = array_replace($oldLineup, $merged[$i] ?? []);
                continue;
            }

            foreach (['startXI', 'substitutes'] as $group) {
                $oldPlayers = collect($oldLineup[$group] ?? [])->pluck('player')->filter();
                foreach (($merged[$i][$group] ?? []) as $index => $entry) {
                    $player = $entry['player'] ?? [];
                    $name = $normalize($player['name'] ?? '');
                    if ($name === '') continue;
                    $oldPlayer = $oldPlayers->first(fn ($candidate) =>
                        $normalize($candidate['name'] ?? '') === $name
                    );
                    if ($oldPlayer) {
                        $mergedPlayer = array_replace($oldPlayer, $player);

                        // API-Football lineups provide their own player IDs, while the
                        // SportAPI IDs belong to a different provider. Build the portrait
                        // URL from the matched API-Football player ID, never the SportAPI ID.
                        $fallbackPhoto = $oldPlayer['photo'] ?? null;
                        $fallbackPlayerId = $oldPlayer['id'] ?? null;
                        if (
                            empty($fallbackPhoto) &&
                            is_numeric($fallbackPlayerId) &&
                            (int) $fallbackPlayerId > 0
                        ) {
                            $fallbackPhoto = 'https://media.api-sports.io/football/players/' . (int) $fallbackPlayerId . '.png';
                        }

                        if (empty($player['photo']) && !empty($fallbackPhoto)) {
                            $mergedPlayer['photo'] = $fallbackPhoto;
                        }

                        $merged[$i][$group][$index]['player'] = $mergedPlayer;
                    }
                }
            }

            if (empty($merged[$i]['substitutes']) && !empty($oldLineup['substitutes'])) {
                $merged[$i]['substitutes'] = $oldLineup['substitutes'];
            }
        }
        return $merged;
    }

    /**
     * Find missing player portraits through Wikipedia's public MediaWiki API.
     * Uses broad footballer searches and larger thumbnails; versioned cache keys
     * ensure earlier cached misses are retried with the improved lookup.
     */
    private function enrichLineupsWithWikipediaPhotos(array $lineups): array
    {
        $normalize = static function ($value): string {
            $value = mb_strtolower(trim((string) $value));
            $value = \Illuminate\Support\Str::ascii($value);
            return preg_replace('/[^a-z0-9]/', '', $value) ?? '';
        };

        foreach ($lineups as &$lineup) {
            $teamName = trim((string) data_get($lineup, 'team.name', ''));

            foreach (['startXI', 'substitutes'] as $group) {
                foreach (($lineup[$group] ?? []) as $index => $entry) {
                    $player = $entry['player'] ?? [];
                    $playerName = trim((string) ($player['name'] ?? ''));

                    if ($playerName === '' || !empty($player['photo'])) {
                        continue;
                    }

                    $cacheKey = 'wikipedia_player_portrait_v2_' . sha1(
                        $normalize($playerName) . '|' . $normalize($teamName)
                    );

                    $photo = Cache::remember($cacheKey, now()->addDays(30), function () use ($playerName, $teamName, $normalize) {
                        try {
                            // Do not require the team name in the main search: Wikipedia
                            // article titles often omit club names and the strict query
                            // was excluding many valid player biographies.
                            $queries = array_values(array_unique(array_filter([
                                $playerName . ' footballer',
                                $playerName . ' football',
                                $playerName . ($teamName !== '' ? ' ' . $teamName : ''),
                            ])));

                            $bestPhoto = null;
                            $bestScore = 0;
                            $wanted = $normalize($playerName);

                            foreach ($queries as $searchQuery) {
                                $response = Http::connectTimeout(3)
                                    ->timeout(6)
                                    ->withHeaders(['User-Agent' => 'FootLive/1.0 (football player portrait lookup)'])
                                    ->get('https://en.wikipedia.org/w/api.php', [
                                        'action' => 'query',
                                        'generator' => 'search',
                                        'gsrsearch' => $searchQuery,
                                        'gsrlimit' => 10,
                                        'prop' => 'pageimages',
                                        'piprop' => 'thumbnail',
                                        'pithumbsize' => 500,
                                        'format' => 'json',
                                        'formatversion' => 2,
                                    ]);

                                if (!$response->successful()) {
                                    continue;
                                }

                                $pages = data_get($response->json(), 'query.pages', []);
                                foreach ($pages as $page) {
                                    $title = $normalize($page['title'] ?? '');
                                    $thumbnail = data_get($page, 'thumbnail.source');

                                    if (!$thumbnail || $title === '') {
                                        continue;
                                    }

                                    similar_text($wanted, $title, $score);
                                    if (str_contains($title, $wanted) || str_contains($wanted, $title)) {
                                        $score = max($score, 90);
                                    }

                                    if ($score > $bestScore) {
                                        $bestScore = $score;
                                        $bestPhoto = $thumbnail;
                                    }
                                }

                                // A strong exact-name result is sufficient; otherwise
                                // try the next broader search phrase.
                                if ($bestScore >= 90) {
                                    break;
                                }
                            }

                            return $bestScore >= 75 ? $bestPhoto : null;
                        } catch (\Throwable $exception) {
                            Log::notice('Wikipedia player portrait lookup failed', [
                                'player' => $playerName,
                                'team' => $teamName,
                                'error' => $exception->getMessage(),
                            ]);
                            return null;
                        }
                    });

                    if (!empty($photo)) {
                        $lineup[$group][$index]['player']['photo'] = $photo;
                    }
                }
            }
        }
        unset($lineup);

        return $lineups;
    }

    /**
     * True when the primary provider has players but no usable portrait URLs.
     */
    private function lineupsNeedPhotos(array $lineups): bool
    {
        foreach ($lineups as $lineup) {
            foreach (['startXI', 'substitutes'] as $group) {
                foreach (($lineup[$group] ?? []) as $entry) {
                    $player = $entry['player'] ?? [];
                    if (!empty($player['name']) && empty($player['photo'])) {
                        return true;
                    }
                }
            }
        }
        return false;
    }

    /**
     * Check whether SportAPI is missing any of the four requested match statistics.
     */
    private function missingImportantStatistics(array $statistics): bool
    {
        $required = ['Corner Kicks', 'Ball Possession', 'Yellow Cards', 'Red Cards'];
        if (count($statistics) < 2) return true;

        for ($i = 0; $i < 2; $i++) {
            $rows = collect($statistics[$i]['statistics'] ?? [])
                ->pluck('type')
                ->map(fn ($type) => mb_strtolower(trim((string) $type)))
                ->all();

            foreach ($required as $type) {
                if (!in_array(mb_strtolower($type), $rows, true)) return true;
            }
        }
        return false;
    }

    public function show(
        MatchGame $match,
        ApiFootballService $apiFootball,
        SportApiService $sportApi
    ) {
        $match->load(['competition', 'homeTeam', 'awayTeam']);

        // Ensure the secondary provider can identify this match even if the scheduled
        // background linker has not attached its fixture ID yet.
        if (
            (int) $match->api_fixture_id <= 0 &&
            $match->starts_at &&
            $match->homeTeam &&
            $match->awayTeam &&
            $apiFootball->remainingRequests() > 0 &&
            Cache::add('api_football_match_link_attempt_' . $match->id, true, now()->addMinutes(5))
        ) {
            $date = $match->starts_at->copy()->timezone('Africa/Casablanca')->toDateString();
            $legacyFixture = $apiFootball->findFixtureForTeamsOnDate(
                $date,
                $match->homeTeam->name,
                $match->awayTeam->name,
                $match->competition?->name
            );
            $legacyId = (int) data_get($legacyFixture, 'fixture.id', 0);
            if ($legacyId > 0) {
                $match->api_fixture_id = $legacyId;
                $match->save();
                Log::info('API-Football fallback fixture linked from match page', [
                    'match_id' => $match->id,
                    'api_fixture_id' => $legacyId,
                ]);
            }
        }

        $oldData = $match->api_fixture_id
            ? $apiFootball->getCachedFixtureData((int) $match->api_fixture_id)
            : ['statistics' => [], 'lineups' => [], 'events' => [], 'fixture' => []];

        // The page is a second safety net: if the scheduled worker has not cached a
        // dataset yet, ask API-Football once. Its service caches the response so
        // subsequent visitors do not generate duplicate requests.
        if ((int) $match->api_fixture_id > 0 && $apiFootball->remainingRequests() > 0) {
            $legacyId = (int) $match->api_fixture_id;
            if (empty($oldData['statistics']) && !Cache::has("api_football_statistics_{$legacyId}") && $apiFootball->remainingRequests() > 0) {
                $oldData['statistics'] = $apiFootball->refreshStatistics($legacyId) ?? [];
            }
            if (empty($oldData['lineups']) && !Cache::has("api_football_lineups_{$legacyId}") && $apiFootball->remainingRequests() > 0) {
                $oldData['lineups'] = $apiFootball->refreshLineups($legacyId) ?? [];
            }
            if (empty($oldData['events']) && !Cache::has("api_football_events_{$legacyId}") && $apiFootball->remainingRequests() > 0) {
                $oldData['events'] = $apiFootball->refreshEvents($legacyId) ?? [];
            }
        }

        $newData = $match->sportapi_fixture_id
            ? $sportApi->getCachedFixtureData((int) $match->sportapi_fixture_id)
            : ['statistics' => [], 'lineups' => [], 'events' => [], 'fixture' => []];

        // SportAPI may provide complete lineups but omit player portraits. In that case,
        // fetch the same lineups once from API-Football so its photo URLs can enrich players.
        $primaryLineups = $newData['lineups'] ?? [];
        $legacyIdForPhotos = (int) $match->api_fixture_id;
        if (
            $legacyIdForPhotos > 0 &&
            !empty($primaryLineups) &&
            $this->lineupsNeedPhotos($primaryLineups) &&
            !Cache::has("api_football_lineups_{$legacyIdForPhotos}") &&
            $apiFootball->remainingRequests() > 0 &&
            Cache::add('api_football_lineup_photos_retry_' . $legacyIdForPhotos, true, now()->addHours(6))
        ) {
            $photoLineups = $apiFootball->refreshLineups($legacyIdForPhotos);
            if (is_array($photoLineups) && !empty($photoLineups)) {
                $oldData['lineups'] = $photoLineups;
                Log::info('API-Football lineup portraits fetched for missing player photos', [
                    'match_id' => $match->id,
                    'api_fixture_id' => $legacyIdForPhotos,
                ]);
            }
        }

        // Fill individual missing statistics from API-Football, even if SportAPI
        // supplied other rows. Throttle to one fallback request per fixture per 10 minutes.
        $primaryStatistics = $newData['statistics'] ?? [];
        $fallbackStatistics = $oldData['statistics'] ?? [];
        if (
            (int) $match->api_fixture_id > 0 &&
            $this->missingImportantStatistics($primaryStatistics) &&
            $this->missingImportantStatistics($fallbackStatistics) &&
            $apiFootball->remainingRequests() > 0 &&
            Cache::add('api_football_missing_stats_retry_' . $match->api_fixture_id, true, now()->addMinutes(10))
        ) {
            $refreshed = $apiFootball->refreshStatistics((int) $match->api_fixture_id);
            if (is_array($refreshed)) {
                $oldData['statistics'] = $refreshed;
                Log::info('API-Football filled missing match statistics', [
                    'match_id' => $match->id,
                    'api_fixture_id' => $match->api_fixture_id,
                    'provider_rows' => array_sum(array_map(
                        static fn ($team) => count($team['statistics'] ?? []),
                        $refreshed
                    )),
                ]);
            }
        }

        Log::info('Match page cached API data loaded', [
            'match_id' => $match->id,
            'sportapi_fixture_id' => $match->sportapi_fixture_id,
            'api_fixture_id' => $match->api_fixture_id,
            'sportapi_statistics_teams' => count($newData['statistics'] ?? []),
            'sportapi_statistics_rows' => array_sum(array_map(
                static fn ($team) => count($team['statistics'] ?? []),
                $newData['statistics'] ?? []
            )),
            'sportapi_lineup_teams' => count($newData['lineups'] ?? []),
            'sportapi_home_starting_players' => count(data_get($newData, 'lineups.0.startXI', [])),
            'sportapi_away_starting_players' => count(data_get($newData, 'lineups.1.startXI', [])),
            'fallback_statistics_teams' => count($oldData['statistics'] ?? []),
            'fallback_lineup_teams' => count($oldData['lineups'] ?? []),
        ]);

        // SportAPI is primary per dataset; API-Football fills only missing datasets.
        $apiData = [];
        $apiData['statistics'] = !empty($newData['statistics'])
            ? $this->mergeStatistics($newData['statistics'], $oldData['statistics'] ?? [])
            : ($oldData['statistics'] ?? []);

        $apiData['lineups'] = !empty($newData['lineups'])
            ? $this->mergeLineups($newData['lineups'], $oldData['lineups'] ?? [])
            : ($oldData['lineups'] ?? []);

        // Wikipedia is the final portrait fallback when both football providers
        // omit a player's photo. It applies to starters and substitutes.
        $apiData['lineups'] = $this->enrichLineupsWithWikipediaPhotos($apiData['lineups']);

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
