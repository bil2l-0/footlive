<?php

namespace App\Services;

use App\Models\MatchGame;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class SportApiService
{
    private function baseUrl(): string
    {
        return rtrim((string) config('services.sportapi.base_url', 'https://sportapi.ai/api'), '/');
    }
    private int $dailyLimit = 233;
    private int $monthlyLimit = 7000;

    public function isConfigured(): bool
    {
        return (bool) config('services.sportapi.enabled', false)
            && is_string(config('services.sportapi.key')) && trim((string) config('services.sportapi.key')) !== '';
    }

    public function remainingRequests(): int
    {
        if (!$this->isConfigured()) return 0;
        $today = now('Africa/Casablanca')->toDateString();
        $monthStart = now('Africa/Casablanca')->startOfMonth()->toDateString();
        $daily = (int) DB::table('sportapi_daily_quotas')->where('quota_date', $today)->value('used_requests');
        $monthly = (int) DB::table('sportapi_daily_quotas')->whereBetween('quota_date', [$monthStart, $today])->sum('used_requests');
        return max(0, min($this->dailyLimit - $daily, $this->monthlyLimit - $monthly));
    }

    /**
     * Sustainable request budget for the current day, respecting both plan limits.
     * Keep a small reserve for daily fixture discovery and pre-match lineup checks.
     */
    public function recommendedDailyBudget(): int
    {
        if (!$this->isConfigured()) return 0;
        $localNow = now('Africa/Casablanca');
        $today = $localNow->toDateString();
        $monthStart = $localNow->copy()->startOfMonth()->toDateString();
        $dailyUsed = (int) DB::table('sportapi_daily_quotas')->where('quota_date', $today)->value('used_requests');
        $monthlyUsed = (int) DB::table('sportapi_daily_quotas')->whereBetween('quota_date', [$monthStart, $today])->sum('used_requests');
        $dailyRemaining = max(0, $this->dailyLimit - $dailyUsed);
        $monthlyRemaining = max(0, $this->monthlyLimit - $monthlyUsed);

        // 233 is the operational daily target; the monthly 7,000 hard cap remains absolute.
        return max(0, min(233, $dailyRemaining, $monthlyRemaining));
    }

    private function reserveRequest(): bool
    {
        if (!$this->isConfigured()) return false;
        $date = now('Africa/Casablanca')->toDateString();
        try {
            return DB::transaction(function () use ($date) {
                DB::table('sportapi_daily_quotas')->insertOrIgnore([
                    'quota_date' => $date, 'used_requests' => 0,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $row = DB::table('sportapi_daily_quotas')->where('quota_date', $date)->lockForUpdate()->first();
                $monthStart = now('Africa/Casablanca')->startOfMonth()->toDateString();
                $monthUsed = (int) DB::table('sportapi_daily_quotas')
                    ->whereBetween('quota_date', [$monthStart, $date])->sum('used_requests');
                if (!$row || $row->used_requests >= $this->dailyLimit || $monthUsed >= $this->monthlyLimit) return false;
                DB::table('sportapi_daily_quotas')->where('id', $row->id)->update([
                    'used_requests' => $row->used_requests + 1, 'updated_at' => now(),
                ]);
                return true;
            }, 5);
        } catch (Throwable $e) {
            Log::error('SportAPI quota reservation failed', ['message' => $e->getMessage()]);
            return false;
        }
    }

    private function request(string $path): ?array
    {
        if (!$this->reserveRequest()) {
            Log::warning('SportAPI quota exhausted or key missing', ['path' => $path]);
            return null;
        }
        try {
            $response = Http::withHeaders(['X-Api-Key' => config('services.sportapi.key')])
                ->acceptJson()->timeout(20)->get($this->baseUrl() . '/' . ltrim($path, '/'));
            if (!$response->successful()) {
                Log::warning('SportAPI HTTP error', ['path' => $path, 'status' => $response->status(), 'body' => Str::limit($response->body(), 500)]);
                return null;
            }
            $json = $response->json();
            if (!is_array($json) || ($json['success'] ?? false) !== true) {
                Log::warning('SportAPI unsuccessful/invalid response', ['path' => $path, 'response' => $json]);
                return null;
            }
            return $json;
        } catch (Throwable $e) {
            Log::error('SportAPI request exception', ['path' => $path, 'message' => $e->getMessage()]);
            return null;
        }
    }

    private function normalizeName(?string $name): string
    {
        $name = Str::ascii(mb_strtolower(trim((string) $name)));
        $name = preg_replace('/\b(football club|soccer club|fc|cf|sc|afc)\b/i', ' ', $name) ?? $name;
        $name = preg_replace('/[^a-z0-9]/', '', $name) ?? '';
        $aliases = [
            'mancity' => 'manchestercity',
            'manutd' => 'manchesterunited',
            'manunited' => 'manchesterunited',
            'spurs' => 'tottenhamhotspur',
            'tottenham' => 'tottenhamhotspur',
            'wolves' => 'wolverhamptonwanderers',
            'wolverhampton' => 'wolverhamptonwanderers',
            'newcastle' => 'newcastleunited',
            'westham' => 'westhamunited',
            'atletico' => 'atleticomadrid',
            'atleticodemadrid' => 'atleticomadrid',
            'psg' => 'parissaintgermain',
            'bayernmunchen' => 'bayernmunich',
            'dortmund' => 'borussiadortmund',
            'internazionale' => 'inter',
            'intermilan' => 'inter',
            'chababbelouizdad' => 'crbelouizdad',
            'shababbelouizdad' => 'crbelouizdad',
            'renaissanceberkane' => 'rsberkane',
            'renaissancesportiveberkane' => 'rsberkane',
            'alahlijeddah' => 'alahli',
            'alahlisaudi' => 'alahli',
            'qadisiya' => 'alqadsiah',
            'alqadisiya' => 'alqadsiah',
            'qadsiyah' => 'alqadsiah',
            'alhilalomdurman' => 'alhilal',
            'alhilalomburman' => 'alhilal',
            'alahly' => 'alahli',
            'alahlly' => 'alahli',
            'alnassrfc' => 'alnassr',
            'racingdesantander' => 'racingsantander',
            'racingclubdesantander' => 'racingsantander',
            'realracingclubdesantander' => 'racingsantander',
            'ittihadjeddah' => 'alittihad',
            'alittihadjeddah' => 'alittihad',
        ];
        return $aliases[$name] ?? $name;
    }

    private function rememberMatchMapping(int $id, array $fixture, MatchGame $match): void
    {
        $apiHome = $this->normalizeName($fixture['home_team'] ?? '');
        $matchHome = $this->normalizeName($match->homeTeam?->name ?? '');
        $homeApiSide = $apiHome !== '' && $apiHome === $matchHome ? 'home' : 'away';

        $match->sportapi_home_api_side = $homeApiSide;
        Cache::put("sportapi_match_map_{$id}", [
            'home_team_name' => $match->homeTeam?->name,
            'away_team_name' => $match->awayTeam?->name,
            'home_api_side' => $homeApiSide,
            'away_api_side' => $homeApiSide === 'home' ? 'away' : 'home',
        ], now()->addDays(30));
    }

    private function matchTeamMap(int $id): array
    {
        $cached = Cache::get("sportapi_match_map_{$id}");
        if (is_array($cached) && !empty($cached)) return $cached;

        $match = MatchGame::with(['homeTeam', 'awayTeam'])
            ->where('sportapi_fixture_id', $id)
            ->first();

        if (!$match || !$match->homeTeam || !$match->awayTeam) return [];

        $homeApiSide = $match->sportapi_home_api_side === 'away' ? 'away' : 'home';
        $map = [
            'home_team_name' => $match->homeTeam->name,
            'away_team_name' => $match->awayTeam->name,
            'home_api_side' => $homeApiSide,
            'away_api_side' => $homeApiSide === 'home' ? 'away' : 'home',
        ];
        Cache::put("sportapi_match_map_{$id}", $map, now()->addDays(30));
        return $map;
    }

    public function findFixtureForMatch(MatchGame $match): ?array
    {
        if (!$this->isConfigured() || !$match->starts_at || !$match->homeTeam || !$match->awayTeam) return null;
        $date = $match->starts_at->copy()->timezone('Africa/Casablanca')->toDateString();
        $cacheKey = 'sportapi_fixtures_date_' . $date;
        $fixtures = Cache::get($cacheKey);
        if (!is_array($fixtures)) {
            $response = $this->request('fixtures/date/' . $date);
            if ($response === null) {
                // A temporary provider/network failure must not suppress fixture discovery for two hours.
                // Keep the empty result briefly so all matches in this scheduler run share one failed request.
                Cache::put($cacheKey, [], now()->addMinutes(2));
                Log::warning('SportAPI fixture date request failed; discovery will retry shortly', [
                    'date' => $date,
                ]);
                return null;
            }
            $fixtures = is_array($response['data'] ?? null) ? $response['data'] : [];
            // Successful non-empty fixture lists are stable for the day. An empty list is retried sooner
            // because the provider may publish/update the day's fixtures after the first request.
            Cache::put(
                $cacheKey,
                $fixtures,
                !empty($fixtures) ? now()->addHours(6) : now()->addMinutes(5)
            );
        }
        $home = $this->normalizeName($match->homeTeam->name);
        $away = $this->normalizeName($match->awayTeam->name);
        $candidates = [];
        foreach ($fixtures as $fixture) {
            $apiHome = $this->normalizeName($fixture['home_team'] ?? '');
            $apiAway = $this->normalizeName($fixture['away_team'] ?? '');
            $same = $home !== '' && $away !== '' && $home === $apiHome && $away === $apiAway;
            $reverse = $home !== '' && $away !== '' && $home === $apiAway && $away === $apiHome;
            if ($same || $reverse) $candidates[] = $fixture;
        }
        if (count($candidates) === 1) {
            $fixture = $candidates[0];
            $id = (int) ($fixture['id'] ?? 0);
            if ($id > 0) {
                Cache::put("sportapi_fixture_{$id}", $fixture, now()->addHours(12));
                $this->rememberMatchMapping($id, $fixture, $match);
            }
            return $fixture;
        }
        if (count($candidates) > 1 && $match->competition?->name) {
            $wanted = $this->normalizeName($match->competition->name);
            $filtered = array_values(array_filter($candidates, fn ($f) => $wanted !== '' && str_contains($this->normalizeName($f['league_name'] ?? ''), $wanted)));
            if (count($filtered) === 1) {
                $fixture = $filtered[0];
                $id = (int) ($fixture['id'] ?? 0);
                if ($id > 0) {
                    Cache::put("sportapi_fixture_{$id}", $fixture, now()->addHours(12));
                    $this->rememberMatchMapping($id, $fixture, $match);
                }
                return $fixture;
            }
        }
        if (count($candidates) > 1) {
            Log::warning('SportAPI fixture match ambiguous; not linking', [
                'match_id' => $match->id,
                'date' => $date,
                'home' => $match->homeTeam->name,
                'away' => $match->awayTeam->name,
                'competition' => $match->competition?->name,
                'candidate_ids' => array_column($candidates, 'id'),
            ]);
        } elseif (count($candidates) === 0) {
            Log::warning('SportAPI fixture not matched; team names need review', [
                'match_id' => $match->id,
                'date' => $date,
                'home' => $match->homeTeam->name,
                'away' => $match->awayTeam->name,
                'competition' => $match->competition?->name,
                'fixtures_on_date' => count($fixtures),
            ]);
        }
        return null;
    }

    public function refreshFixture(int $id): ?array
    {
        if ($id <= 0) return null;
        $data = $this->request('fixtures/' . $id);
        if ($data === null) return null;
        $fixture = array_replace(Cache::get("sportapi_fixture_{$id}", []), $data['fixture'] ?? []);
        Cache::put("sportapi_fixture_{$id}", $fixture, now()->addHours(12));
        Log::info('SportAPI fixture metadata refreshed', ['fixture_id' => $id, 'status' => $fixture['status'] ?? null]);
        return $fixture;
    }

    public function refreshStatistics(int $id): ?array
    {
        if ($id <= 0) return null;
        $data = $this->request('fixtures/' . $id . '/stats');
        if ($data === null) return null;
        if (!in_array($data['available'] ?? true, [true, 1, '1', 'true'], true) || !is_array($data['data'] ?? null)) {
            Log::warning('SportAPI statistics payload is unavailable or has an unexpected shape', [
                'fixture_id' => $id,
                'available' => $data['available'] ?? null,
                'success' => $data['success'] ?? null,
                'data_type' => gettype($data['data'] ?? null),
                'data_keys' => is_array($data['data'] ?? null) ? array_keys($data['data']) : [],
            ]);
            return null;
        }
        $map = [
            'shots' => 'Total Shots', 'shots_on_target' => 'Shots on Goal',
            'shots_off_target' => 'Shots off Goal', 'fouls' => 'Fouls',
            'total_passes' => 'Total passes', 'pass_accuracy' => 'Passes %',
            'tackles' => 'Tackles', 'tackle_success' => 'Tackle Success %', 'saves' => 'Goalkeeper Saves',
            'yellow_cards' => 'Yellow Cards', 'red_cards' => 'Red Cards',
            'corners' => 'Corner Kicks', 'corner_kicks' => 'Corner Kicks',
            'possession' => 'Ball Possession',
        ];
        $result = [];
        $fixtureMeta = Cache::get("sportapi_fixture_{$id}", []);
        $teamMap = $this->matchTeamMap($id);
        foreach (['home', 'away'] as $localSide) {
            $side = $teamMap[$localSide . '_api_side'] ?? $localSide;
            $values = $data['data'][$side] ?? [];
            $rows = [];
            foreach ($map as $key => $label) {
                if (array_key_exists($key, $values) && $values[$key] !== null) {
                    $value = $values[$key];
                    if (in_array($key, ['pass_accuracy', 'possession'], true) && is_numeric($value)) $value .= '%';
                    $rows[] = ['type' => $label, 'value' => $value];
                }
            }
            $result[] = ['team' => ['name' => $teamMap[$localSide . '_team_name'] ?? ($fixtureMeta[$side . '_team'] ?? $side)], 'statistics' => $rows];
        }
        Cache::put("sportapi_statistics_{$id}", $result, now()->addHours(3));
        Log::info('SportAPI statistics refreshed', [
            'fixture_id' => $id,
            'home_rows' => count($result[0]['statistics'] ?? []),
            'away_rows' => count($result[1]['statistics'] ?? []),
        ]);
        return $result;
    }

    public function refreshEvents(int $id): ?array
    {
        if ($id <= 0) return null;
        $data = $this->request('fixtures/' . $id . '/events');
        if ($data === null || !is_array($data['data'] ?? null)) return null;
        $events = [];
        foreach ($data['data'] as $event) {
            $kind = strtolower((string) ($event['event_type'] ?? $event['type'] ?? ''));
            $side = strtolower((string) ($event['team_side'] ?? ''));
            $fixtureMeta = Cache::get("sportapi_fixture_{$id}", []);
            $teamMap = $this->matchTeamMap($id);
            $localSide = $side === ($teamMap['home_api_side'] ?? 'home') ? 'home' : ($side === ($teamMap['away_api_side'] ?? 'away') ? 'away' : '');
            $teamName = $localSide !== ''
                ? ($teamMap[$localSide . '_team_name'] ?? ($fixtureMeta[$side . '_team'] ?? $side))
                : ($event['team_name'] ?? '');
            $minuteRaw = (string) ($event['minute'] ?? '0');
            preg_match('/(\d+)/', $minuteRaw, $minuteMatch);
            $minute = (int) ($minuteMatch[1] ?? 0);
            $extra = $event['extra_minute'] ?? null;
            if ($extra === null && preg_match('/\+(\d+)/', $minuteRaw, $extraMatch)) $extra = $extraMatch[1];
            $player = $event['player_name'] ?? data_get($event, 'player.name');
            $inRaw = $event['player_in_name'] ?? data_get($event, 'player_in.name') ?? data_get($event, 'substitute.name') ?? data_get($event, 'assist.name') ?? ($event['player_in'] ?? null) ?? $event['related_player_name'] ?? $event['substitute_name'] ?? null;
            $outRaw = $event['player_out_name'] ?? data_get($event, 'player_out.name') ?? ($event['player_out'] ?? null) ?? $player;
            $inPlayer = is_array($inRaw) ? ($inRaw['name'] ?? null) : $inRaw;
            $outPlayer = is_array($outRaw) ? ($outRaw['name'] ?? null) : $outRaw;
            $isSub = str_contains($kind, 'sub');
            $isGoal = str_contains($kind, 'goal') || (str_contains($kind, 'penalty') && (str_contains($kind, 'miss') || str_contains($kind, 'saved')));
            $isCard = str_contains($kind, 'card');
            $type = $isSub ? 'subst' : ($isGoal ? 'Goal' : ($isCard ? 'Card' : (str_contains($kind, 'assist') ? 'Assist' : (str_contains($kind, 'var') ? 'Var' : 'Other'))));
            $detail = (string) ($event['extra_info'] ?? $event['detail'] ?? $event['description'] ?? $kind);
            if ($isSub && empty($inPlayer) && preg_match('/^(.+?)\\s+for\\s+(.+)$/i', $detail, $subMatch)) {
                $inPlayer = trim($subMatch[1]);
                if (empty($outPlayer)) $outPlayer = trim($subMatch[2]);
            }
            $card = str_contains($kind, 'red') ? 'Red' : (str_contains($kind, 'yellow') ? 'Yellow' : null);
            $events[] = [
                'time' => ['elapsed' => $minute, 'extra' => is_numeric($extra) ? (int) $extra : null],
                'team' => ['name' => $teamName],
                'type' => $type,
                'detail' => $detail,
                'comments' => $detail,
                'player' => ['name' => $isSub ? $outPlayer : $player],
                'assist' => ['name' => $isSub ? $inPlayer : ($event['assist_name'] ?? data_get($event, 'assist.name') ?? (is_string($event['assist'] ?? null) ? $event['assist'] : null))],
                'missed_penalty' => str_contains($kind, 'miss') || str_contains(strtolower($detail), 'missed') || str_contains(strtolower($detail), 'saved'),
                'card' => $card,
                'own_goal' => str_contains(strtolower($detail), 'own goal') || str_contains($kind, 'own_goal'),
                'penalty' => str_contains(strtolower($detail), 'penalty') || str_contains($kind, 'penalty'),
                'source_id' => $event['id'] ?? null,
            ];
        }
        Cache::put("sportapi_events_{$id}", $events, now()->addHours(3));
        Log::info('SportAPI events refreshed', ['fixture_id' => $id, 'events_count' => count($events)]);
        return $events;
    }

    public function refreshLineups(int $id): ?array
    {
        if ($id <= 0) return null;
        $key = "sportapi_lineups_{$id}";
        if (Cache::has($key)) return Cache::get($key);
        $data = $this->request('fixtures/' . $id . '/lineups');
        if ($data === null) return null;
        if (!in_array($data['available'] ?? false, [true, 1, '1', 'true'], true) || !is_array($data['data'] ?? null)) {
            Log::warning('SportAPI lineups payload is unavailable or has an unexpected shape', [
                'fixture_id' => $id,
                'available' => $data['available'] ?? null,
                'success' => $data['success'] ?? null,
                'data_type' => gettype($data['data'] ?? null),
                'data_keys' => is_array($data['data'] ?? null) ? array_keys($data['data']) : [],
            ]);
            return null;
        }

        // Some competitions publish the starting XI before substitute benches are complete.
        // Accept both teams' starters independently; an empty bench must not hide the whole lineup.
        $homeData = $data['data']['home'] ?? $data['data']['teams']['home'] ?? [];
        $awayData = $data['data']['away'] ?? $data['data']['teams']['away'] ?? [];
        $homeStarters = $homeData['starters'] ?? $homeData['startXI'] ?? $homeData['starting_xi'] ?? [];
        $awayStarters = $awayData['starters'] ?? $awayData['startXI'] ?? $awayData['starting_xi'] ?? [];
        if (empty($homeStarters) || empty($awayStarters)) {
            Log::info('SportAPI lineups not ready: both starting XIs are required', [
                'fixture_id' => $id,
                'home_starters' => count($homeStarters),
                'away_starters' => count($awayStarters),
            ]);
            return null;
        }

        $homeData['starters'] = $homeStarters;
        $awayData['starters'] = $awayStarters;
        $homeData['subs'] = $homeData['subs'] ?? $homeData['substitutes'] ?? [];
        $awayData['subs'] = $awayData['subs'] ?? $awayData['substitutes'] ?? [];
        $data['data']['home'] = $homeData;
        $data['data']['away'] = $awayData;
        $result = [];
        $teamMap = $this->matchTeamMap($id);
        $fixtureMeta = Cache::get("sportapi_fixture_{$id}", []);
        $apiSides = [
            ['api' => $teamMap['home_api_side'] ?? 'home', 'local' => 'home'],
            ['api' => $teamMap['away_api_side'] ?? 'away', 'local' => 'away'],
        ];
        foreach ($apiSides as $sideInfo) {
            $side = $sideInfo['api'];
            $localSide = $sideInfo['local'];
            $team = $data['data'][$side] ?? [];
            $starters = [];
            foreach (($team['starters'] ?? []) as $player) {
                $starters[] = ['player' => [
                    'id' => $player['id'] ?? null, 'name' => $player['name'] ?? 'Player',
                    'number' => $player['shirt'] ?? null, 'pos' => $player['position'] ?? null,
                    'grid' => $player['grid'] ?? null, 'photo' => $player['photo'] ?? null,
                ]];
            }
            // Create approximate pitch rows from positions when the provider has no exact grid.
            $positionGroups = ['gk' => [], 'def' => [], 'mid' => [], 'att' => []];
            foreach ($starters as $index => $starter) {
                $position = strtolower((string) ($starter['player']['pos'] ?? ''));
                $group = (str_contains($position, 'goal') || in_array($position, ['gk', 'g'], true))
                    ? 'gk'
                    : ((str_contains($position, 'def') || $position === 'd')
                        ? 'def'
                        : ((str_contains($position, 'mid') || $position === 'm') ? 'mid' : 'att'));
                $positionGroups[$group][] = $index;
            }
            $hasRecognizedPositions = !empty($positionGroups['gk']) || !empty($positionGroups['def']) || !empty($positionGroups['mid']);
            $rowNumber = 1;
            if ($hasRecognizedPositions) {
                foreach (['gk', 'def', 'mid', 'att'] as $group) {
                    foreach ($positionGroups[$group] as $column => $starterIndex) {
                        if (empty($starters[$starterIndex]['player']['grid'])) {
                            $starters[$starterIndex]['player']['grid'] = $rowNumber . ':' . ($column + 1);
                        }
                    }
                    if (!empty($positionGroups[$group])) $rowNumber++;
                }
            }

            $subs = [];
            foreach (($team['subs'] ?? []) as $player) {
                $subs[] = ['player' => [
                    'id' => $player['id'] ?? null, 'name' => $player['name'] ?? 'Player',
                    'number' => $player['shirt'] ?? null, 'pos' => $player['position'] ?? null,
                    'photo' => $player['photo'] ?? null,
                ]];
            }
            $result[] = [
                'team' => ['name' => $teamMap[$localSide . '_team_name'] ?? ($fixtureMeta[$side . '_team'] ?? ucfirst($localSide)), 'id' => null],
                'formation' => $team['formation'] ?? (
                    count($positionGroups['def']) > 0 && count($positionGroups['mid']) > 0
                        ? count($positionGroups['def']) . '-' . count($positionGroups['mid']) . '-' . count($positionGroups['att'])
                        : null
                ),
                'startXI' => $starters,
                'substitutes' => $subs,
                'coach' => ['name' => $team['coach'] ?? null],
            ];
        }
        Cache::put($key, $result, now()->addDays(30));
        Log::info('SportAPI lineups cached', [
            'fixture_id' => $id,
            'home_starters' => count($result[0]['startXI'] ?? []),
            'away_starters' => count($result[1]['startXI'] ?? []),
            'home_substitutes' => count($result[0]['substitutes'] ?? []),
            'away_substitutes' => count($result[1]['substitutes'] ?? []),
        ]);
        return $result;
    }

    public function getCachedFixtureData(int $id): array
    {
        return [
            'statistics' => Cache::get("sportapi_statistics_{$id}", []),
            'lineups' => Cache::get("sportapi_lineups_{$id}", []),
            'events' => Cache::get("sportapi_events_{$id}", []),
            'fixture' => Cache::get("sportapi_fixture_{$id}", []),
        ];
    }
}
