<?php

namespace App\Services;

use App\Models\Competition;
use App\Models\MatchGame;
use App\Models\Team;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class FlashscoreService
{
    private const SITE = 'https://www.flashscore.com';
    private const FEED = 'https://global.flashscore.ninja/2/x/feed/';
    private const DEFAULT_SIGN = 'SW9D1eZo';

    /**
     * Synchronize yesterday, today and tomorrow using one scoreboard feed
     * per day. The feed is Flashscore's own public website data transport.
     */
    public function syncWindow(): array
    {
        $timezone = 'Africa/Casablanca';
        $now = now($timezone);
        $offset = (int) $now->utcOffset() / 60;

        $result = [
            'days' => [],
            'matches_seen' => 0,
            'matches_created' => 0,
            'matches_updated' => 0,
            'teams_created_or_updated' => 0,
            'competitions_created_or_updated' => 0,
            'errors' => [],
        ];

        $detailsAttempts = 0;

        foreach ([-1, 0, 1] as $dayOffset) {
            try {
                $feed = $this->fetchDayFeed($dayOffset, $offset);
                $matches = $this->parseMatchFeed($feed);
                $dayResult = [
                    'offset' => $dayOffset,
                    'matches' => count($matches),
                    'created' => 0,
                    'updated' => 0,
                ];

                foreach ($matches as $row) {
                    try {
                        $saved = $this->upsertMatch($row);

                        if (
                            $saved !== 'skipped' &&
                            $detailsAttempts < 8 &&
                            in_array($row['status'], ['scheduled', 'live', 'finished'], true)
                        ) {
                            $detailsAttempts += $this->syncMatchInfo($row['match_id']);
                        }

                        if ($saved === 'created') {
                            $dayResult['created']++;
                            $result['matches_created']++;
                        } elseif ($saved === 'updated') {
                            $dayResult['updated']++;
                            $result['matches_updated']++;
                        }
                        $result['teams_created_or_updated'] += $saved === 'skipped' ? 0 : 2;
                        $result['competitions_created_or_updated'] += $saved === 'skipped' ? 0 : 1;
                    } catch (Throwable $e) {
                        $result['errors'][] = ($row['match_id'] ?? 'unknown') . ': ' . $e->getMessage();
                        Log::warning('Flashscore match sync failed', [
                            'match_id' => $row['match_id'] ?? null,
                            'message' => $e->getMessage(),
                        ]);
                    }
                }

                $result['matches_seen'] += count($matches);
                $result['days'][] = $dayResult;
            } catch (Throwable $e) {
                $result['errors'][] = 'day ' . $dayOffset . ': ' . $e->getMessage();
                Log::error('Flashscore day feed failed', [
                    'day_offset' => $dayOffset,
                    'message' => $e->getMessage(),
                ]);
            }
        }

        return $result;
    }

    private function feedSign(bool $refresh = false): string
    {
        if ($refresh) {
            Cache::forget('footlive_flashscore_feed_sign');
        }

        return Cache::remember('footlive_flashscore_feed_sign', now()->addHours(6), function () {
            try {
                $response = Http::withHeaders([
                    'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/130.0.0.0 Safari/537.36',
                    'Accept-Language' => 'en-US,en;q=0.9',
                ])->timeout(20)->get(self::SITE . '/');

                if ($response->successful() && preg_match('/feed_sign\s*[:=]\s*["\']([A-Za-z0-9_-]{4,32})["\']/', $response->body(), $match)) {
                    return $match[1];
                }
            } catch (Throwable $e) {
                Log::notice('Could not refresh Flashscore feed signature', [
                    'message' => $e->getMessage(),
                ]);
            }

            return self::DEFAULT_SIGN;
        });
    }

    private function fetchDayFeed(int $dayOffset, int $timezoneOffset): string
    {
        $name = "f_1_{$dayOffset}_{$timezoneOffset}_en_1";
        $url = self::FEED . $name;

        $request = function (string $sign) use ($url) {
            return Http::withHeaders([
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/130.0.0.0 Safari/537.36',
                'Accept' => '*/*',
                'Accept-Language' => 'en-US,en;q=0.9',
                'Referer' => self::SITE . '/',
                'Origin' => self::SITE,
                'x-fsign' => $sign,
            ])->timeout(35)->get($url);
        };

        $response = $request($this->feedSign());

        if ($response->status() === 401 || $response->status() === 403) {
            $response = $request($this->feedSign(true));
        }

        if (!$response->successful()) {
            throw new RuntimeException("Flashscore feed HTTP {$response->status()} ({$name})");
        }

        return trim($response->body());
    }

    /**
     * Decode Flashscore's delimited scoreboard records:
     * records "~", fields "¬", key/value "÷".
     */
    /**
     * Fetch referee and venue from Flashscore's match-summary feed.
     * This is throttled per match and only attempted for nearby fixtures.
     */
    private function syncMatchInfo(string $matchId): int
    {
        $match = MatchGame::where('flashscore_match_id', $matchId)->first();

        if (
            !$match ||
            ($match->referee && $match->venue) ||
            !$match->starts_at ||
            !$match->starts_at->between(now('UTC')->subHours(24), now('UTC')->addHours(24))
        ) {
            return 0;
        }

        $cacheKey = "footlive_flashscore_info_checked_{$matchId}";
        if (!Cache::add($cacheKey, true, now()->addHours(3))) {
            return 0;
        }

        $feedName = "df_sui_1_{$matchId}";
        $url = self::FEED . $feedName;

        $request = function (string $sign) use ($url) {
            return Http::withHeaders([
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/130.0.0.0 Safari/537.36',
                'Accept' => '*/*',
                'Accept-Language' => 'en-US,en;q=0.9',
                'Referer' => self::SITE . '/',
                'Origin' => self::SITE,
                'x-fsign' => $sign,
            ])->timeout(25)->get($url);
        };

        try {
            $response = $request($this->feedSign());

            if ($response->status() === 401 || $response->status() === 403) {
                Cache::forget($cacheKey);
                $response = $request($this->feedSign(true));
            }

            if (!$response->successful()) {
                throw new RuntimeException("Flashscore match info HTTP {$response->status()} ({$matchId})");
            }

            $body = $response->body();
            $referee = null;
            $venue = null;

            if (preg_match('/MIT÷REF¬MIV÷([^¬~]*)/', $body, $found)) {
                $referee = $this->clean($found[1]);
            }

            if (preg_match('/MIT÷VEN¬MIV÷([^¬~]*)/', $body, $found)) {
                $venue = $this->clean($found[1]);
            }

            $updates = [];
            if ($referee && !$match->referee) $updates['referee'] = $referee;
            if ($venue && !$match->venue) $updates['venue'] = $venue;

            if ($updates) {
                $updates['flashscore_updated_at'] = now();
                $match->update($updates);
            }

            return 1;
        } catch (Throwable $e) {
            // Avoid hammering a match whose details feed is temporarily empty
            // or blocked; retry it after a short cooldown.
            Cache::put($cacheKey, true, now()->addMinutes(30));
            Log::notice('Flashscore match info fetch failed', [
                'match_id' => $matchId,
                'message' => $e->getMessage(),
            ]);

            return 1;
        }
    }

    private function parseMatchFeed(string $body): array
    {
        $header = [];
        $matches = [];

        foreach (explode('~', $body) as $chunk) {
            $record = [];

            foreach (explode('¬', $chunk) as $pair) {
                $parts = explode('÷', $pair, 2);
                if (count($parts) === 2 && !array_key_exists($parts[0], $record)) {
                    $record[$parts[0]] = $parts[1];
                }
            }

            if (isset($record['ZA'])) {
                $header = $record;
                continue;
            }

            if (empty($record['AA'])) {
                continue;
            }

            $matchId = trim((string) $record['AA']);
            if (!preg_match('/^[A-Za-z0-9]{6,16}$/', $matchId)) {
                continue;
            }

            $homeName = $this->clean($record['FH'] ?? null) ?: $this->clean($record['AE'] ?? null);
            $awayName = $this->clean($record['FK'] ?? null) ?: $this->clean($record['AF'] ?? null);
            $timestamp = $this->toInt($record['AD'] ?? null);

            if (!$homeName || !$awayName || !$timestamp) {
                continue;
            }

            $matches[] = [
                'match_id' => $matchId,
                'starts_at' => Carbon::createFromTimestampUTC($timestamp),
                'status' => $this->mapStatus($record['AB'] ?? null, $record['AC'] ?? null),
                'round' => $this->clean($record['ER'] ?? null),
                'home_score' => $this->toInt($record['AG'] ?? null),
                'away_score' => $this->toInt($record['AH'] ?? null),
                'home' => [
                    'id' => $this->clean($record['PX'] ?? null),
                    'name' => $homeName,
                    'short_name' => $this->clean($record['WM'] ?? null),
                    'logo' => $this->imageUrl($record['OA'] ?? null),
                ],
                'away' => [
                    'id' => $this->clean($record['PY'] ?? null),
                    'name' => $awayName,
                    'short_name' => $this->clean($record['WN'] ?? null),
                    'logo' => $this->imageUrl($record['OB'] ?? null),
                ],
                'competition' => [
                    'id' => $this->clean($header['ZE'] ?? null) ?: $this->clean($header['ZEE'] ?? null),
                    'name' => $this->competitionName($header['ZA'] ?? null),
                    'country' => $this->clean($header['ZY'] ?? null),
                    'logo' => $this->imageUrl($header['OAJ'] ?? null),
                ],
            ];
        }

        return $matches;
    }

    private function upsertMatch(array $row): string
    {
        if (empty($row['home']['id']) || empty($row['away']['id']) || empty($row['competition']['id'])) {
            return 'skipped';
        }

        $home = $this->syncTeam($row['home']);
        $away = $this->syncTeam($row['away']);
        $competition = $this->syncCompetition($row['competition']);

        $match = MatchGame::where('flashscore_match_id', $row['match_id'])->first();

        // Link a pre-existing manually-created fixture only on an exact,
        // direction-sensitive team-name match close to the kickoff time.
        if (!$match) {
            $candidates = MatchGame::with(['homeTeam', 'awayTeam'])
                ->whereBetween('starts_at', [
                    $row['starts_at']->copy()->subHours(6),
                    $row['starts_at']->copy()->addHours(6),
                ])
                ->get()
                ->filter(function (MatchGame $candidate) use ($row) {
                    return $this->normalize($candidate->homeTeam?->name) === $this->normalize($row['home']['name'])
                        && $this->normalize($candidate->awayTeam?->name) === $this->normalize($row['away']['name']);
                });

            if ($candidates->count() === 1) {
                $match = $candidates->first();
            } elseif ($candidates->count() > 1) {
                Log::warning('Flashscore match sync skipped ambiguous manual match', [
                    'flashscore_match_id' => $row['match_id'],
                    'candidate_ids' => $candidates->pluck('id')->all(),
                ]);
                return 'skipped';
            }
        }

        $created = !$match;

        $data = [
            'competition_id' => $competition->id,
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
            'starts_at' => $row['starts_at'],
            'status' => $row['status'],
            'round' => $row['round'],
            'flashscore_match_id' => $row['match_id'],
            'flashscore_updated_at' => now(),
        ];

        // Flashscore only publishes scores after kickoff. Never erase a
        // previously stored score just because a field is absent in a feed.
        if ($row['home_score'] !== null) {
            $data['home_score'] = $row['home_score'];
        }
        if ($row['away_score'] !== null) {
            $data['away_score'] = $row['away_score'];
        }

        if ($match) {
            $match->fill($data)->save();
        } else {
            MatchGame::create($data);
        }

        return $created ? 'created' : 'updated';
    }

    private function syncTeam(array $data): Team
    {
        $team = Team::where('flashscore_team_id', $data['id'])->first();

        if (!$team) {
            $matches = Team::all()->filter(
                fn (Team $candidate) =>
                    $this->normalize($candidate->name) === $this->normalize($data['name'])
            );

            if ($matches->count() === 1) {
                $team = $matches->first();
            }
        }

        $values = array_filter([
            'name' => $data['name'],
            'short_name' => $data['short_name'],
            'logo' => $data['logo'],
            'flashscore_team_id' => $data['id'],
        ], fn ($value) => $value !== null && $value !== '');

        if ($team) {
            $team->fill($values)->save();
            return $team;
        }

        return Team::create($values);
    }

    private function syncCompetition(array $data): Competition
    {
        $competition = Competition::where(
            'flashscore_competition_id',
            $data['id']
        )->first();

        if (!$competition) {
            $matches = Competition::all()->filter(function (Competition $candidate) use ($data) {
                return $this->normalize($candidate->name) === $this->normalize($data['name'])
                    && (
                        empty($candidate->country) ||
                        $this->normalize($candidate->country) === $this->normalize($data['country'])
                    );
            });

            if ($matches->count() === 1) {
                $competition = $matches->first();
            }
        }

        $values = array_filter([
            'name' => $data['name'],
            'country' => $data['country'],
            'logo' => $data['logo'],
            'flashscore_competition_id' => $data['id'],
            'is_active' => true,
        ], fn ($value) => $value !== null && $value !== '');

        if ($competition) {
            $competition->fill($values)->save();
            return $competition;
        }

        return Competition::create($values);
    }

    private function mapStatus(?string $bucket, ?string $stage): string
    {
        $stage = (int) $stage;
        $bucket = (int) $bucket;

        if (in_array($stage, [4], true)) return 'postponed';
        if (in_array($stage, [5], true)) return 'cancelled';
        if (in_array($stage, [36], true)) return 'interrupted';
        if (in_array($stage, [37, 54], true)) return 'finished';

        return match ($bucket) {
            2 => 'live',
            3 => 'finished',
            default => 'scheduled',
        };
    }

    private function competitionName(?string $value): ?string
    {
        $value = $this->clean($value);
        if (!$value) return null;
        if (str_contains($value, ':')) {
            return trim(substr($value, strpos($value, ':') + 1));
        }
        return $value;
    }

    private function imageUrl(?string $value): ?string
    {
        $value = $this->clean($value);
        if (!$value) return null;
        if (str_starts_with($value, 'http://') || str_starts_with($value, 'https://')) return $value;
        if (!preg_match('/\.(png|jpe?g|webp|svg)$/i', $value)) return null;
        return 'https://static.flashscore.com/res/image/data/' . ltrim($value, '/');
    }

    private function clean(?string $value): ?string
    {
        $value = trim(str_replace("\xc2\xa0", ' ', (string) $value));
        return in_array($value, ['', '-', '–', '—', '?', 'N/A'], true) ? null : $value;
    }

    private function toInt(?string $value): ?int
    {
        if ($value === null || trim($value) === '' || !preg_match('/-?\d+/', $value, $match)) {
            return null;
        }
        return (int) $match[0];
    }

    private function normalize(?string $value): string
    {
        $value = mb_strtolower(trim((string) $value));
        $value = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value) ?: $value;
        $value = preg_replace('/\b(fc|cf|sc|afc|club)\b/i', ' ', $value) ?? $value;
        return preg_replace('/[^a-z0-9]/', '', strtolower($value)) ?? '';
    }
}
