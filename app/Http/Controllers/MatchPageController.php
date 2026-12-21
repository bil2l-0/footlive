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
                    foreach (['player', 'assist'] as $personKey) {
                        $candidateName = trim((string) data_get($event, $personKey . '.name', ''));
                        if ($candidateName !== '' && !preg_match('/[\\x{0600}-\\x{06FF}]/u', $candidateName)) {
                            $existing[$personKey]['name_en'] = $candidateName;
                        }
                        if (empty(data_get($existing, $personKey . '.name')) && $candidateName !== '') {
                            $existing[$personKey]['name'] = $candidateName;
                        }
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
                foreach (['startXI', 'substitutes'] as $group) {
                    foreach (($merged[$i][$group] ?? []) as $playerIndex => $entry) {
                        $candidateName = trim((string) data_get($entry, 'player.name', ''));
                        if ($candidateName !== '' && !preg_match('/[\\x{0600}-\\x{06FF}]/u', $candidateName)) {
                            $merged[$i][$group][$playerIndex]['player']['name_en'] = $candidateName;
                        }
                    }
                }
                continue;
            }

            foreach (['startXI', 'substitutes'] as $group) {
                $oldPlayers = collect($oldLineup[$group] ?? [])->pluck('player')->filter();
                foreach (($merged[$i][$group] ?? []) as $index => $entry) {
                    $player = $entry['player'] ?? [];
                    $name = $normalize($player['name'] ?? '');
                    $playerNumber = trim((string) ($player['number'] ?? ''));
                    if ($name === '' && $playerNumber === '') continue;
                    $oldPlayer = $oldPlayers->first(fn ($candidate) =>
                        ($name !== '' && $normalize($candidate['name'] ?? '') === $name) ||
                        ($playerNumber !== '' && (string) ($candidate['number'] ?? '') === $playerNumber)
                    );
                    if ($oldPlayer) {
                        $mergedPlayer = array_replace($oldPlayer, $player);
                        $candidateEnglishName = trim((string) ($oldPlayer['name_en'] ?? $oldPlayer['name'] ?? ''));
                        if ($candidateEnglishName !== '' && !preg_match('/[\\x{0600}-\\x{06FF}]/u', $candidateEnglishName)) {
                            $mergedPlayer['name_en'] = $candidateEnglishName;
                        } elseif (!empty($oldPlayer['name_en'])) {
                            $mergedPlayer['name_en'] = $oldPlayer['name_en'];
                        }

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
     * Arabic-only primary lineups need one API-Football refresh to preserve
     * the original Latin-script player names when that provider has them.
     */
    private function lineupsNeedEnglishNames(array $lineups): bool
    {
        foreach ($lineups as $lineup) {
            foreach (['startXI', 'substitutes'] as $group) {
                foreach (($lineup[$group] ?? []) as $entry) {
                    $player = $entry['player'] ?? [];
                    $name = trim((string) ($player['name'] ?? ''));
                    if (
                        $name !== '' &&
                        empty($player['name_en']) &&
                        preg_match('/[\\x{0600}-\\x{06FF}]/u', $name)
                    ) {
                        return true;
                    }
                }
            }
        }
        return false;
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

                    $cacheKey = 'wikipedia_player_portrait_v3_' . sha1(
                        $normalize($playerName) . '|' . $normalize($teamName)
                    );

                    // Cache successful portraits for 30 days, but cache misses briefly.
                    // A temporary Wikipedia timeout must never hide a portrait for a month.
                    $photo = Cache::get($cacheKey);
                    if ($photo === null) {
                        try {
                            $response = Http::connectTimeout(2)
                                ->timeout(4)
                                ->withHeaders(['User-Agent' => 'FootLive/1.0 (player portrait lookup; contact: support.footlive@gmail.com)'])
                                ->get('https://en.wikipedia.org/w/api.php', [
                                    'action' => 'query',
                                    'generator' => 'search',
                                    'gsrsearch' => $playerName . ' footballer',
                                    'gsrnamespace' => 0,
                                    'gsrlimit' => 8,
                                    'prop' => 'pageimages',
                                    'piprop' => 'thumbnail',
                                    'pithumbsize' => 500,
                                    'format' => 'json',
                                    'formatversion' => 2,
                                ]);

                            $bestPhoto = null;
                            $bestScore = 0;
                            if ($response->successful()) {
                                $pages = data_get($response->json(), 'query.pages', []);
                                $wanted = $normalize($playerName);
                                foreach ($pages as $page) {
                                    $title = $normalize($page['title'] ?? '');
                                    $thumbnail = data_get($page, 'thumbnail.source');
                                    if (!$thumbnail || $title === '') continue;
                                    similar_text($wanted, $title, $score);
                                    if (str_contains($title, $wanted) || str_contains($wanted, $title)) {
                                        $score = max($score, 90);
                                    }
                                    if ($score > $bestScore) {
                                        $bestScore = $score;
                                        $bestPhoto = $thumbnail;
                                    }
                                }
                            }

                            if ($bestPhoto && $bestScore >= 65) {
                                $photo = $bestPhoto;
                                Cache::put($cacheKey, $photo, now()->addDays(30));
                            } else {
                                Cache::put($cacheKey, false, now()->addMinutes(30));
                            }
                        } catch (\Throwable $exception) {
                            Log::notice('Wikipedia player portrait lookup failed', [
                                'player' => $playerName,
                                'team' => $teamName,
                                'error' => $exception->getMessage(),
                            ]);
                            Cache::put($cacheKey, false, now()->addMinutes(10));
                        }
                    }

                    if (is_string($photo) && filter_var($photo, FILTER_VALIDATE_URL)) {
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


    /**
     * Convert KoraFor's game payload into the structure consumed by match-live.
     * Player identities are resolved from game.members; portrait URLs are not guessed.
     */
    private function normalizeKoraForData(array $payload): array
    {
        $game = $payload['game'] ?? [];
        $home = $game['homeCompetitor'] ?? [];
        $away = $game['awayCompetitor'] ?? [];
        $members = collect($game['members'] ?? [])->keyBy(fn ($member) => (int) ($member['id'] ?? 0));
        $lineups = [];

        foreach ([$home, $away] as $competitor) {
            $source = $competitor['lineups'] ?? [];
            $starting = [];
            $substitutes = [];

            foreach (($source['members'] ?? []) as $entry) {
                $memberId = (int) ($entry['id'] ?? 0);
                $identity = $members->get($memberId, []);
                $athleteId = (int) ($identity['athleteId'] ?? 0);
                $imageVersion = max(1, (int) ($identity['imageVersion'] ?? 1));
                $yard = $entry['yardFormation'] ?? [];
                $grid = !empty($yard['line']) && !empty($yard['fieldPosition'])
                    ? ((int) $yard['line'] . ':' . (int) $yard['fieldPosition'])
                    : null;

                $playerName = trim((string) ($identity['name'] ?? ($entry['name'] ?? '')));
                $player = [
                    'id' => $memberId,
                    'name' => $playerName,
                    'name_en' => (function () use ($identity, $playerName) {
                        $storedEnglish = trim((string) ($identity['name_en'] ?? ''));
                        if ($storedEnglish !== '' && !preg_match('/[\\x{0600}-\\x{06FF}]/u', $storedEnglish)) {
                            return $storedEnglish;
                        }
                        return ($playerName !== '' && !preg_match('/[\\x{0600}-\\x{06FF}]/u', $playerName)) ? $playerName : null;
                    })(),
                    'number' => $identity['jerseyNumber'] ?? null,
                    'pos' => data_get($entry, 'formation.shortName', data_get($entry, 'position.shortName')),
                    'grid' => $grid,
                    'photo' => $athleteId > 0
                        ? "https://imagecache.365scores.com/image/upload/f_png,w_128,h_128,c_limit/v{$imageVersion}/Athletes/{$athleteId}"
                        : null,
                    'rating' => $entry['ranking'] ?? null,
                    'statistics' => $entry['stats'] ?? [],
                ];

                $row = ['player' => $player];
                if ((int) ($entry['status'] ?? 0) === 1) {
                    $starting[] = $row;
                } elseif ((int) ($entry['status'] ?? 0) === 2) {
                    $substitutes[] = $row;
                }
            }

            $lineups[] = [
                'team' => ['id' => $competitor['id'] ?? null, 'name' => $competitor['name'] ?? ''],
                'formation' => $source['formation'] ?? null,
                'startXI' => $starting,
                'substitutes' => $substitutes,
            ];
        }

        $events = [];
        foreach (($game['events'] ?? []) as $event) {
            $competitorId = (int) ($event['competitorId'] ?? 0);
            $eventType = $event['eventType'] ?? [];
            $eventName = trim((string) ($eventType['name'] ?? ''));
            $subTypeName = trim((string) ($eventType['subTypeName'] ?? ''));
            $detail = trim($eventName . ($subTypeName !== '' ? ' - ' . $subTypeName : ''));
            $eventTypeId = (int) ($eventType['id'] ?? 0);
            $lower = mb_strtolower($detail);

            $type = 'other';
            if ($eventTypeId === 1 || str_contains($lower, 'هدف') || str_contains($lower, 'goal')) $type = 'Goal';
            elseif ($eventTypeId === 2 || str_contains($lower, 'بطاقة صفراء') || str_contains($lower, 'yellow')) $type = 'Card';
            elseif ($eventTypeId === 3 || str_contains($lower, 'بطاقة حمراء') || str_contains($lower, 'red')) $type = 'Card';
            elseif ($eventTypeId === 1000 || str_contains($lower, 'تبديل') || str_contains($lower, 'substitution')) $type = 'subst';

            $playerId = (int) ($event['playerId'] ?? 0);
            $player = $members->get($playerId, []);
            $extraPlayerId = (int) data_get($event, 'extraPlayers.0', 0);
            $extraPlayer = $members->get($extraPlayerId, []);

            // In KoraFor substitution events playerId is the incoming player
            // and extraPlayers[0] is the outgoing player. Other events use
            // playerId for the actor and extraPlayers[0] for the assist/related player.
            $eventPlayer = $type === 'subst' ? $extraPlayer : $player;
            $relatedPlayer = $type === 'subst' ? $player : $extraPlayer;
            $eventPlayerId = $type === 'subst' ? $extraPlayerId : $playerId;
            $relatedPlayerId = $type === 'subst' ? $playerId : $extraPlayerId;

            $isPenalty = str_contains($lower, 'جزاء') || str_contains($lower, 'penalty');
            $isOwnGoal = str_contains($lower, 'عكسي') || str_contains($lower, 'own goal');

            $events[] = [
                'time' => [
                    'elapsed' => (int) ($event['gameTime'] ?? 0),
                    'extra' => (int) ($event['addedTime'] ?? 0),
                ],
                'type' => $type,
                'detail' => $detail !== '' ? $detail : $eventName,
                'comments' => $detail,
                // match-live explicitly recognizes the canonical home/away
                // markers, avoiding Arabic/Latin team-name normalization mismatches.
                'team' => [
                    'id' => $competitorId,
                    'name' => $competitorId === (int) ($home['id'] ?? 0) ? 'home' : 'away',
                ],
                'player' => [
                    'id' => $eventPlayerId,
                    'name' => $eventPlayer['name'] ?? '',
                    'name_en' => $eventPlayer['name_en'] ?? ((isset($eventPlayer['name']) && !preg_match('/[\\x{0600}-\\x{06FF}]/u', (string) $eventPlayer['name'])) ? $eventPlayer['name'] : null),
                ],
                'assist' => [
                    'id' => $relatedPlayerId,
                    'name' => $relatedPlayer['name'] ?? '',
                    'name_en' => $relatedPlayer['name_en'] ?? ((isset($relatedPlayer['name']) && !preg_match('/[\\x{0600}-\\x{06FF}]/u', (string) $relatedPlayer['name'])) ? $relatedPlayer['name'] : null),
                ],
                'card' => $eventTypeId === 3 || str_contains($lower, 'حمراء') || str_contains($lower, 'red') ? 'Red' : 'Yellow',
                'penalty' => $isPenalty,
                'own_goal' => $isOwnGoal,
            ];
        }

        // KoraFor supplies player-level statistics inside each lineup entry.
        // Aggregate only additive metrics; possession and corners stay unavailable
        // because this game response does not provide those team-level values.
        $buildTeamStats = function (array $competitor) use ($events): array {
            $totals = [];
            $completedPasses = 0;
            $attemptedPasses = 0;
            $statNames = [
                3 => 'Total Shots',
                4 => 'Shots on Goal',
                5 => 'Shots off Goal',
                23 => 'Goalkeeper Saves',
                39 => 'Tackles',
                42 => 'Fouls',
            ];

            foreach (($competitor['lineups']['members'] ?? []) as $member) {
                foreach (($member['stats'] ?? []) as $stat) {
                    $typeId = (int) ($stat['type'] ?? 0);
                    $value = trim((string) ($stat['value'] ?? ''));
                    if (isset($statNames[$typeId]) && is_numeric($value)) {
                        $key = $statNames[$typeId];
                        $totals[$key] = ($totals[$key] ?? 0) + (float) $value;
                    }

                    if ($typeId === 19 && preg_match('/^(\\d+)\\s*\\/\\s*(\\d+)/', $value, $parts)) {
                        $completedPasses += (int) $parts[1];
                        $attemptedPasses += (int) $parts[2];
                    }
                }
            }

            $competitorId = (int) ($competitor['id'] ?? 0);
            $yellow = 0;
            $red = 0;
            foreach ($events as $event) {
                if ((int) ($event['team']['id'] ?? 0) !== $competitorId || ($event['type'] ?? '') !== 'Card') continue;
                if (($event['card'] ?? '') === 'Red') $red++;
                else $yellow++;
            }
            if ($yellow > 0) $totals['Yellow Cards'] = $yellow;
            if ($red > 0) $totals['Red Cards'] = $red;
            if ($attemptedPasses > 0) {
                $totals['Total passes'] = $attemptedPasses;
                $totals['Passes %'] = round(($completedPasses / $attemptedPasses) * 100);
            }

            return collect($totals)->map(fn ($value, $type) => [
                'type' => $type,
                'value' => (string) (is_float($value) && floor($value) === $value ? (int) $value : $value),
            ])->values()->all();
        };

        $statistics = [
            ['team' => ['id' => $home['id'] ?? null, 'name' => $home['name'] ?? ''], 'statistics' => $buildTeamStats($home)],
            ['team' => ['id' => $away['id'] ?? null, 'name' => $away['name'] ?? ''], 'statistics' => $buildTeamStats($away)],
        ];

        // KoraFor may also return match-level statistics separately from player stats.
        // Merge those rows by competitorId so possession is not lost.
        $matchStatistics = data_get($payload, 'stats.statistics', data_get($payload, 'statistics', data_get($game, 'statistics', [])));
        if (is_array($matchStatistics)) {
            $statNameMap = [
                'الاستحواذ' => 'Ball Possession',
                'ball possession' => 'Ball Possession',
                'إجمالي التسديدات' => 'Total Shots',
                'التسديدات' => 'Total Shots',
                'التسديدات على المرمى' => 'Shots on Goal',
                'التسديدات خارج المرمى' => 'Shots off Goal',
                'الركنيات' => 'Corner Kicks',
                'الركلات الركنية' => 'Corner Kicks',
                'الأخطاء' => 'Fouls',
                'أخطاء' => 'Fouls',
                'البطاقات الصفراء' => 'Yellow Cards',
                'البطاقات الحمراء' => 'Red Cards',
                'إجمالي التمريرات' => 'Total passes',
                'دقة التمرير' => 'Passes %',
                'تصديات الحارس' => 'Goalkeeper Saves',
            ];

            foreach ($matchStatistics as $row) {
                if (!is_array($row)) continue;
                $competitorId = (int) ($row['competitorId'] ?? data_get($row, 'competitor.id', 0));
                $side = $competitorId === (int) ($home['id'] ?? 0) ? 0
                    : ($competitorId === (int) ($away['id'] ?? 0) ? 1 : null);
                if ($side === null) continue;

                $rawName = trim((string) ($row['name'] ?? $row['type'] ?? ''));
                $key = $statNameMap[mb_strtolower($rawName)] ?? $statNameMap[$rawName] ?? $rawName;
                if ($key === '') continue;

                $value = $row['value'] ?? null;
                if (($value === null || $value === '') && isset($row['valuePercentage']) && is_numeric($row['valuePercentage'])) {
                    $percentage = (float) $row['valuePercentage'];
                    $value = (string) round($percentage <= 1 ? $percentage * 100 : $percentage) . '%';
                }
                if ($value === null || $value === '') continue;

                $existing = collect($statistics[$side]['statistics'])->keyBy('type');
                $existing->put($key, ['type' => $key, 'value' => (string) $value]);
                $statistics[$side]['statistics'] = $existing->values()->all();
            }
        }

        $minute = $game['gameTime'] ?? null;
        return [
            'statistics' => $statistics,
            'lineups' => $lineups,
            'events' => $events,
            'fixture' => [
                'league' => ['name' => $game['competitionDisplayName'] ?? null],
                'venue' => ['name' => data_get($game, 'venue.name')],
                'referee' => data_get($game, 'officials.0.name'),
                'status' => [
                    'long' => $game['statusText'] ?? '',
                    'elapsed' => is_numeric($minute) ? (int) $minute : null,
                ],
            ],
        ];
    }

    public function show(
        MatchGame $match,
        ApiFootballService $apiFootball,
        SportApiService $sportApi
    ) {
        $match->load(['competition', 'homeTeam', 'awayTeam']);

        // KoraFor is authoritative once a SirTV match ID has been linked.
        // Bypass both legacy football providers on match-page requests.
        if (is_array($match->korafor_data) && !empty($match->korafor_data['game'])) {
            $game = $match->korafor_data['game'];
            if (is_numeric(data_get($game, 'homeCompetitor.score'))) $match->home_score = (int) data_get($game, 'homeCompetitor.score');
            if (is_numeric(data_get($game, 'awayCompetitor.score'))) $match->away_score = (int) data_get($game, 'awayCompetitor.score');
            if (is_numeric(data_get($game, 'gameTime'))) $match->live_minute = (int) data_get($game, 'gameTime');

            return view('match-live', [
                'match' => $match,
                'apiData' => $this->normalizeKoraForData($match->korafor_data),
            ]);
        }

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
            ($this->lineupsNeedPhotos($primaryLineups) || $this->lineupsNeedEnglishNames($primaryLineups)) &&
            !Cache::has("api_football_lineups_{$legacyIdForPhotos}") &&
            $apiFootball->remainingRequests() > 0 &&
            Cache::add('api_football_lineup_photos_retry_' . $legacyIdForPhotos, true, now()->addMinutes(15))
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
