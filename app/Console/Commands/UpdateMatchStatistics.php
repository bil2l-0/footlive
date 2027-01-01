<?php

namespace App\Console\Commands;

use App\Models\Competition;
use App\Models\MatchGame;
use App\Services\ApiFootballService;
use App\Services\SportApiService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class UpdateMatchStatistics extends Command
{
    protected $signature = 'footlive:update-statistics';

    protected $description = 'SportAPI primary match details with API-Football fallback';

    public function handle(ApiFootballService $api, SportApiService $sportApi): int
    {
        $this->info('Starting FootLive SportAPI / API-Football fallback manager...');
        Log::info('FootLive statistics command started', [
            'sportapi_configured' => $sportApi->isConfigured(),
            'api_football_configured' => (bool) (config('services.api_football.key') || config('services.api_football.secondary_key')),
            'sportapi_remaining' => $sportApi->remainingRequests(),
            'api_football_remaining' => $api->remainingRequests(),
        ]);

        try {
            // التأكد من وجود مفتاح واحد على الأقل.
            $legacyConfigured = (bool) (
                config('services.api_football.key') ||
                config('services.api_football.secondary_key')
            );

            if (!$legacyConfigured && !$sportApi->isConfigured()) {
                $this->error('Both SportAPI and API-Football keys are missing.');

                Log::error('FootLive: API-Football keys are missing.');

                return self::FAILURE;
            }

            if (!$sportApi->isConfigured()) {
                $this->warn('SPORTAPI_KEY is missing; using API-Football only where its fixture ID is available.');
                Log::warning('SportAPI is not configured; legacy provider fallback only.');
            }

            // 1. ربط مباريات Admin with API-Football fallback IDs.
            $linked = 0;

            if ($legacyConfigured && $api->remainingRequests() > 0) {
                $linked = $this->linkMissingFixtures($api);
            }

            // Start SportAPI immediately. Fixture IDs are already discovered for today's
            // matches, so delaying all details until one hour before the first kickoff
            // can leave results/events/lineups idle even when the provider has data.
            $sportTimezone = 'Africa/Casablanca';
            $sportDayStart = now($sportTimezone)->copy()->startOfDay()->utc();
            $sportDayEnd = now($sportTimezone)->copy()->endOfDay()->utc();
            $sportApiCycleStarted = $sportApi->isConfigured();
            $sportDailyMatches = MatchGame::whereBetween('starts_at', [
                    now($sportTimezone)->copy()->subDay()->startOfDay()->utc(),
                    $sportDayEnd,
                ])
                ->whereIn('status', ['scheduled', 'live', 'finished'])
                ->orderBy('starts_at')
                ->get();

            $sportApiLinked = ($sportApi->isConfigured() && $sportApiCycleStarted)
                ? $this->linkMissingSportApiFixtures($sportApi)
                : 0;

            // 2. مزامنة النتائج والحالات لمباريات اليوم والأمس.
            $synced = 0;

            if ($legacyConfigured && $api->remainingRequests() > 0) {
                $synced = $this->syncFixtureResults($api);
            }

            $this->info("Newly linked Admin matches to API-Football: {$linked}");
            $this->info("Newly linked Admin matches to SportAPI: {$sportApiLinked}");

            $unlinkedCount = MatchGame::with(['homeTeam', 'awayTeam'])
                ->whereIn('status', ['scheduled', 'live'])
                ->whereBetween('starts_at', [$sportDayStart, $sportDayEnd])
                ->where(function ($query) {
                    $query->whereNull('sportapi_fixture_id')->orWhere('sportapi_fixture_id', 0);
                })
                ->where(function ($query) {
                    $query->whereNull('api_fixture_id')->orWhere('api_fixture_id', 0);
                })
                ->count();

            if ($unlinkedCount > 0) {
                Log::warning('FootLive matches still have no provider fixture ID after linking', [
                    'count' => $unlinkedCount,
                    'date' => now('Africa/Casablanca')->toDateString(),
                ]);
                $this->warn("Matches still without SportAPI/API-Football fixture IDs: {$unlinkedCount}");
            }
            $this->info("Matches with updated results/status: {$synced}");

            // Do not infer full-time from elapsed wall-clock time.
            // Only an explicit finished status from a match-data provider may end a match.
            $autoFinished = 0;

            // Clean up old finished matches that still have a saved player URL.
            $clearedFinishedStreams = $this->clearFinishedMatchStreams();

            $this->info("Unlinked overdue live matches marked finished: {$autoFinished}");
            $this->info("Finished-match stream URLs cleared: {$clearedFinishedStreams}");

            // 4. SportAPI is primary for match details; API-Football fills missing datasets only.
            $timezone = 'Africa/Casablanca';
            $dayStart = now($timezone)->startOfDay()->utc();
            $dayEnd = now($timezone)->endOfDay()->utc();
            $dailyMatches = MatchGame::whereBetween('starts_at', [
                    now($timezone)->copy()->subDay()->startOfDay()->utc(),
                    $dayEnd,
                ])
                ->orderBy('starts_at')->get();

            $liveMatches = $dailyMatches->filter(function (MatchGame $match) {
                if (((int) $match->sportapi_fixture_id <= 0 && (int) $match->api_fixture_id <= 0) || !$match->starts_at) return false;
                // Include matches from the last 24 hours so completed fixtures can
                // still receive final scores, events and statistics when providers
                // publish their data late or the earlier bot cycle missed them.
                return $match->status === 'live' ||
                    ($match->starts_at->lte(now('UTC')) && $match->starts_at->gte(now('UTC')->subHours(24)));
            })->values();

            $remaining = $sportApiCycleStarted ? $sportApi->remainingRequests() : 0;
            $dailyBudget = $sportApiCycleStarted ? $sportApi->recommendedDailyBudget() : 0;
            $dailyDetailBudget = max(0, $dailyBudget - 25); // reserve part of the 233 daily requests for fixture discovery and one-time lineups
            $interval = $this->getDailyMatchUpdateInterval($dailyMatches->count(), $dailyDetailBudget);

            $this->info("Live matches with SportAPI fixture: {$liveMatches->count()}");
            $this->info("SportAPI requests remaining: {$remaining}");
            $this->info("Daily SportAPI allocation: {$dailyBudget} total / {$dailyDetailBudget} match-detail requests; {$dailyMatches->count()} matches today.");
            $this->info("Adaptive match-details interval: {$interval} minutes");

            // Fair queue across datasets: avoid statistics starving events and fixture updates.
            $detailJobs = [];
            foreach ($liveMatches as $match) {
                $sportId = (int) $match->sportapi_fixture_id;
                foreach (['statistics', 'events', 'fixture'] as $dataset) {
                    if ($dataset === 'fixture' && $sportId <= 0) continue;
                    $cacheId = $sportId > 0 ? (string) $sportId : 'legacy_' . (int) $match->api_fixture_id;
                    $lastKey = "sportapi_{$dataset}_last_{$cacheId}";
                    $lastAt = (int) Cache::get($lastKey, 0);

                    // If statistics have never been published (or the cached
                    // response contains no usable rows), retry quickly instead
                    // of waiting the full adaptive interval and leaving the
                    // match permanently blank during live play.
                    $datasetInterval = $interval;
                    if ($dataset === 'statistics' && $sportId > 0) {
                        $cachedStats = Cache::get("sportapi_statistics_{$sportId}", []);
                        $hasUsableStats = collect($cachedStats)->contains(
                            fn ($teamStats) => !empty($teamStats['statistics'] ?? [])
                        );
                        if (!$hasUsableStats) {
                            $datasetInterval = min($datasetInterval, 5);
                        }
                    }

                    if ($lastAt && (now()->timestamp - $lastAt) < ($datasetInterval * 60)) continue;
                    $detailJobs[] = [
                        'match' => $match,
                        'dataset' => $dataset,
                        'sport_id' => $sportId,
                        'cache_id' => $cacheId,
                        'last_at' => $lastAt,
                        'interval' => $datasetInterval,
                    ];
                }
            }
            Log::info('FootLive statistics queue prepared', [
                'daily_matches' => $dailyMatches->count(),
                'live_matches_with_fixture' => $liveMatches->count(),
                'detail_jobs_ready' => count($detailJobs),
                'update_interval_minutes' => $interval,
                'sportapi_remaining' => $remaining,
                'daily_budget' => $dailyBudget,
            ]);
            // Sort across all matches by oldest refresh, then dataset priority.
            // Without the dataset tie-breaker, the first match consumed all 3
            // requests (stats + events + fixture) before other live matches got stats.
            $datasetPriority = ['statistics' => 0, 'events' => 1, 'fixture' => 2];
            usort($detailJobs, function ($a, $b) use ($datasetPriority) {
                $byAge = $a['last_at'] <=> $b['last_at'];
                if ($byAge !== 0) return $byAge;
                $byDataset = ($datasetPriority[$a['dataset']] ?? 9) <=> ($datasetPriority[$b['dataset']] ?? 9);
                if ($byDataset !== 0) return $byDataset;
                return $a['match']->starts_at <=> $b['match']->starts_at;
            });
            $maxRequestsPerRun = 3;
            $selectedJobs = array_slice($detailJobs, 0, $maxRequestsPerRun);
            Log::info('FootLive statistics jobs selected', [
                'selected_count' => count($selectedJobs),
                'jobs' => array_map(fn ($job) => [
                    'match_id' => $job['match']->id,
                    'dataset' => $job['dataset'],
                    'sportapi_fixture_id' => $job['sport_id'],
                    'api_fixture_id' => $job['match']->api_fixture_id,
                    'last_refresh_timestamp' => $job['last_at'],
                ], $selectedJobs),
            ]);

            foreach ($selectedJobs as $job) {
                /** @var MatchGame $match */
                $match = $job['match'];
                $dataset = $job['dataset'];
                $sportId = $job['sport_id'];
                $cacheId = $job['cache_id'];
                $lastKey = "sportapi_{$dataset}_last_{$cacheId}";
                $fixtureSuccessKey = "sportapi_fixture_success_{$sportId}";

                $this->line("Refreshing SportAPI {$dataset} for fixture " . ($sportId ?: 'legacy') . " (match {$match->id}).");
                $data = $sportId > 0
                    ? match ($dataset) {
                        'statistics' => $sportApi->refreshStatistics($sportId),
                        'events' => $sportApi->refreshEvents($sportId),
                        default => $sportApi->refreshFixture($sportId),
                    }
                    : null;
                Log::info('FootLive SportAPI dataset attempt completed', [
                    'match_id' => $match->id,
                    'dataset' => $dataset,
                    'sportapi_fixture_id' => $sportId,
                    'returned_type' => gettype($data),
                    'returned_count' => is_countable($data) ? count($data) : null,
                    'empty' => empty($data),
                ]);

                $needsFallback = empty($data);
                if ($dataset === 'statistics' && !empty($data)) {
                    $needsFallback = collect($data)->contains(fn ($teamStats) => count($teamStats['statistics'] ?? []) < 8);
                } elseif ($dataset === 'events' && !empty($data)) {
                    $needsFallback = collect($data)->contains(fn ($event) =>
                        ($event['type'] ?? '') === 'Other' ||
                        (($event['type'] ?? '') === 'subst' && empty(data_get($event, 'assist.name')))
                    );
                }

                if ($dataset !== 'fixture' && $needsFallback && $legacyConfigured && (int) $match->api_fixture_id > 0) {
                    $legacyId = (int) $match->api_fixture_id;
                    $legacyCacheKey = $dataset === 'statistics' ? "api_football_statistics_{$legacyId}" : "api_football_events_{$legacyId}";
                    $attemptKey = "api_football_fallback_last_{$dataset}_{$legacyId}";
                    $attemptHours = $dataset === 'statistics' ? 12 : 6;

                    if (Cache::has($legacyCacheKey)) {
                        $this->line("Using cached API-Football {$dataset} fallback for fixture {$legacyId}.");
                        $data = Cache::get($legacyCacheKey) ?? [];
                        $hasUsableFallback = is_array($data) && !empty($data);
                        Cache::put($attemptKey, true, $hasUsableFallback ? now()->addHours($attemptHours) : now()->addMinutes(15));
                    } elseif (!Cache::has($attemptKey) && $api->remainingRequests() > 0) {
                        $this->warn("SportAPI {$dataset} is missing/partial for {$sportId}; requesting API-Football fallback.");
                        $data = $dataset === 'statistics' ? $api->refreshStatistics($legacyId) : $api->refreshEvents($legacyId, 180);
                        $hasUsableFallback = is_array($data) && !empty($data);
                        Cache::put($attemptKey, true, $hasUsableFallback ? now()->addHours($attemptHours) : now()->addMinutes(15));
                        if (!$hasUsableFallback) Cache::put($legacyCacheKey, [], now()->addMinutes(15));
                        else Cache::put($legacyCacheKey, $data, now()->addHours($attemptHours));
                    }
                }

                Cache::put($lastKey, now()->timestamp, now()->addDays(2));

                if ($dataset === 'fixture' && is_array($data) && !empty($data)) {
                    Cache::put($fixtureSuccessKey, true, now()->addDays(7));
                    $fixtureStatus = strtoupper((string) ($data['status'] ?? ''));
                    $previousStatus = $match->status;
                    $newStatus = match ($fixtureStatus) {
                        // KoraFor is the sole authority for confirming full-time.
                        // API-Football may provide scores/stats but cannot finish a match.
                        'FT', 'AET', 'PENS' => $match->status,
                        'LIVE', '1H', '2H', 'HT', 'ET' => 'live',
                        'SCHEDULED' => 'scheduled',
                        'POSTPONED' => 'postponed',
                        'CANCELLED', 'CANCELED' => 'cancelled',
                        'SUSPENDED' => 'suspended',
                        default => $match->status,
                    };

                    // A provider can publish an incorrect LIVE/FT flag before kickoff.
                    // The scheduled kickoff time is the hard boundary for status and score.
                    $matchStarted = $match->starts_at && $match->starts_at->lte(now('UTC'));
                    if (!$matchStarted) {
                        $newStatus = (
                            $match->stream_url
                            && $match->starts_at
                            && $match->starts_at->lte(now('UTC')->addMinutes(15))
                        ) ? 'starting_soon' : 'scheduled';
                        $match->home_score = null;
                        $match->away_score = null;
                        $match->live_minute = null;
                        $match->ended_at = null;
                        $match->finished_at = null;
                    }

                    // Initialize 0-0 exactly once when the fixture first becomes live.
                    if ($matchStarted && $previousStatus !== 'live' && $newStatus === 'live') {
                        $match->home_score = 0;
                        $match->away_score = 0;
                    }

                    $match->status = $newStatus;

                    // Never accept a provider score before the scheduled kickoff.
                    // Once started, SportAPI fixture data can update the real score.
                    if ($matchStarted && in_array($newStatus, ['live', 'finished'], true)) {
                        if (array_key_exists('home_score', $data) && $data['home_score'] !== null) {
                            $match->home_score = (int) $data['home_score'];
                        }
                        if (array_key_exists('away_score', $data) && $data['away_score'] !== null) {
                            $match->away_score = (int) $data['away_score'];
                        }
                    }
                    if ($matchStarted && is_numeric($data['minute'] ?? null)) {
                        $match->live_minute = (int) $data['minute'];
                    }
                    if ($match->isDirty()) $match->save();
                }

                if (empty($data)) $this->warn("No {$dataset} data for match {$match->id} from either provider.");
            }

            // Check lineups once published; retry only every 15 minutes until available.
            // Keep checking recent finished matches too: SportAPI may publish
            // historical lineups up to about an hour after the final whistle.
            $lineupWindowStart = now('UTC')->copy()->subHours(24);
            $lineupWindowEnd = now('UTC')->copy()->addMinutes(20);
            $lineupMatches = MatchGame::where(function ($query) {
                $query->where(function ($ids) {
                    $ids->whereNotNull('sportapi_fixture_id')->where('sportapi_fixture_id', '>', 0);
                })->orWhere(function ($ids) {
                    $ids->whereNotNull('api_fixture_id')->where('api_fixture_id', '>', 0);
                });
            })
                ->whereBetween('starts_at', [$lineupWindowStart, $lineupWindowEnd])
                ->orderBy('starts_at')->get();

            Log::info('FootLive lineup queue prepared', [
                'matches_in_window' => $lineupMatches->count(),
                'window_start_utc' => $lineupWindowStart->toDateTimeString(),
                'window_end_utc' => $lineupWindowEnd->toDateTimeString(),
            ]);

            foreach ($lineupMatches as $match) {
                $sportId = (int) $match->sportapi_fixture_id;
                $legacyId = (int) $match->api_fixture_id;
                $lineupKey = $sportId > 0 ? "sportapi_lineups_{$sportId}" : "api_football_lineups_{$legacyId}";
                $lastKey = $sportId > 0 ? "sportapi_lineups_last_{$sportId}" : "api_football_lineups_last_refresh_{$legacyId}";
                if (Cache::has($lineupKey)) {
                    Log::info('FootLive lineup refresh skipped: cached data exists', [
                        'match_id' => $match->id,
                        'sportapi_fixture_id' => $sportId,
                        'api_fixture_id' => $legacyId,
                        'cached_lineup_teams' => count((array) Cache::get($lineupKey, [])),
                    ]);
                    // SportAPI lineups omit player photos/IDs in its documented payload.
                    // Enrich the already-cached XI from API-Football once when that detail is missing.
                    if ($sportId > 0 && $legacyId > 0 && !Cache::has("api_football_lineups_{$legacyId}") && $legacyConfigured && $api->remainingRequests() > 0) {
                        $cachedSportLineups = Cache::get($lineupKey, []);
                        $needsPlayerEnrichment = collect($cachedSportLineups)->contains(function ($lineup) {
                            $players = collect($lineup['startXI'] ?? [])->merge($lineup['substitutes'] ?? []);
                            return $players->contains(function ($entry) {
                                $player = $entry['player'] ?? [];
                                return empty($player['photo']) || empty($player['id']);
                            });
                        });
                        if ($needsPlayerEnrichment) {
                            $this->line("Enriching cached SportAPI lineup with API-Football player details for match {$match->id}.");
                            $api->refreshLineups($legacyId);
                        }
                    }
                    continue;
                }
                $lastAt = (int) Cache::get($lastKey, 0);
                // Missing lineups are retried every five minutes while the
                // match is near kickoff/live; a 15-minute delay was too long
                // and caused repeated skips during the match.
                if ($lastAt && (now()->timestamp - $lastAt) < 5 * 60) {
                    Log::info('FootLive lineup refresh skipped: retry interval not elapsed', [
                        'match_id' => $match->id,
                        'sportapi_fixture_id' => $sportId,
                        'api_fixture_id' => $legacyId,
                        'seconds_since_last_attempt' => now()->timestamp - $lastAt,
                    ]);
                    continue;
                }

                $allowSportApiLineup = $sportId > 0;
                if ($allowSportApiLineup) {
                    $lineupDailyKey = 'sportapi_lineup_checks_' . now('UTC')->toDateString();
                    if ((int) Cache::get($lineupDailyKey, 0) >= 60) {
                        $allowSportApiLineup = false;
                    } else {
                        Cache::add($lineupDailyKey, 0, now('UTC')->endOfDay());
                        Cache::increment($lineupDailyKey);
                    }
                }

                if ($allowSportApiLineup) $this->line("Checking SportAPI lineups for fixture {$sportId}.");
                $lineups = $allowSportApiLineup ? $sportApi->refreshLineups($sportId) : null;
                $lineupsIncomplete = empty($lineups) || count($lineups) < 2 || collect($lineups)->contains(fn ($lineup) => empty($lineup['startXI']) || empty($lineup['substitutes']));
                if ($lineupsIncomplete && $legacyConfigured && $legacyId > 0 && $api->remainingRequests() > 0) {
                    $lineups = $api->refreshLineups($legacyId);
                }
                Cache::put($lastKey, now()->timestamp, now()->addDays(2));
                if (!empty($lineups)) $this->info("Lineups saved for match {$match->id}.");
                else $this->warn("Lineups are not published yet for match {$match->id}.");
                // Continue checking the remaining fixtures; one unavailable lineup
                // must not block every other match in this scheduler run.
            }

            $this->info("SportAPI requests remaining: " . $sportApi->remainingRequests());
            $this->info("API-Football requests remaining: " . ($legacyConfigured ? $api->remainingRequests() : 0));

            $this->newLine();

            $this->info(
                'API requests used today: ' . $api->usedRequests()
            );

            $this->info(
                'API requests remaining: ' . $api->remainingRequests()
            );

            Log::info('FootLive statistics command completed', [
                'sportapi_remaining' => $sportApi->remainingRequests(),
                'api_football_remaining' => $legacyConfigured ? $api->remainingRequests() : 0,
            ]);
            $this->info('Smart update completed.');

            return self::SUCCESS;

        } catch (Throwable $e) {
            Log::error('FOOTLIVE UPDATE STATISTICS FAILED', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ]);

            $this->error(
                'FOOTLIVE UPDATE ERROR: ' . $e->getMessage()
            );

            $this->error('FILE: ' . $e->getFile());
            $this->error('LINE: ' . $e->getLine());

            return self::FAILURE;
        }
    }

    /**
     * Dynamic fair interval based on the complete daily fixture count and
     * the actual remaining request budget. Each fixture alternates between
     * one statistics request and one events request per turn.
     */
    private function getDailyMatchUpdateInterval(int $dailyMatchCount, int $budget): int
    {
        if ($dailyMatchCount <= 0 || $budget <= 0) {
            return 120;
        }

        // Three endpoint checks (stats, events, fixture) per match over an expected 120-minute match.
        $rawInterval = (int) ceil((360 * $dailyMatchCount) / $budget);

        // Round upward to five-minute steps; never poll faster than every 5 minutes.
        return max(5, (int) (ceil($rawInterval / 5) * 5));
    }

    /**
     * ربط مباريات Admin مع API-Football.
     */
    private function linkMissingFixtures(ApiFootballService $api): int
    {
        $start = now('Africa/Casablanca')
            ->subDay()
            ->startOfDay()
            ->utc();

        $end = now('Africa/Casablanca')
            ->addDays(7)
            ->endOfDay()
            ->utc();

        $matches = MatchGame::with([
                'homeTeam',
                'awayTeam',
                'competition',
            ])
            ->where(function ($query) {
                $query->whereNull('api_fixture_id')->orWhere('api_fixture_id', 0)
                    ->orWhereNull('competition_id')
                    ->orWhereHas('competition', function ($competitionQuery) {
                        $competitionQuery->whereNull('competition_type');
                    });
            })
            ->whereIn('status', ['scheduled', 'live', 'finished'])
            ->whereBetween('starts_at', [$start, $end])
            ->get();

        $linked = 0;

        foreach ($matches as $match) {
            if ($api->remainingRequests() <= 0) {
                break;
            }

            if (
                !$match->homeTeam ||
                !$match->awayTeam ||
                !$match->starts_at
            ) {
                continue;
            }

            $date = $match->starts_at->copy()
                ->timezone('Africa/Casablanca')
                ->toDateString();

            $fixture = $api->findFixtureForTeamsOnDate(
                $date,
                $match->homeTeam->name,
                $match->awayTeam->name,
                $match->competition?->name
            );

            $fixtureId = (int) ($fixture['fixture']['id'] ?? 0);

            if ($fixtureId > 0) {
                $this->saveCompetitionMetadata($match, $fixture);
                $match->api_fixture_id = $fixtureId;
                $match->api_home_team_id = (int) data_get($fixture, 'teams.home.id', 0) ?: null;
                $match->api_away_team_id = (int) data_get($fixture, 'teams.away.id', 0) ?: null;
                $match->save();

                $linked++;

                $this->info(
                    "Linked Admin match {$match->id} => fixture {$fixtureId}; competition: " .
                    ($match->competition?->name ?? 'unknown')
                );
            }
        }

        return $linked;
    }

    /**
     * Link admin matches to SportAPI fixture IDs without reusing API-Football IDs.
     */
    private function linkMissingSportApiFixtures(SportApiService $sportApi): int
    {
        $start = now('Africa/Casablanca')->subDay()->startOfDay()->utc();
        $end = now('Africa/Casablanca')->endOfDay()->utc();
        $matches = MatchGame::with(['homeTeam', 'awayTeam', 'competition'])
            ->where(function ($query) {
                $query->whereNull('sportapi_fixture_id')->orWhere('sportapi_fixture_id', 0);
            })
            ->whereIn('status', ['scheduled', 'live', 'finished'])
            ->whereBetween('starts_at', [$start, $end])
            ->orderBy('starts_at')
            ->get();

        $linked = 0;
        foreach ($matches as $match) {
            $fixture = $sportApi->findFixtureForMatch($match);
            $fixtureId = (int) ($fixture['id'] ?? 0);
            if ($fixtureId <= 0) continue;

            $match->sportapi_fixture_id = $fixtureId;
            $matchStarted = $match->starts_at && $match->starts_at->lte(now('UTC'));

            if (!$matchStarted) {
                // Never let a pre-kickoff provider LIVE/FT flag or stale score
                // turn an upcoming fixture into a finished match.
                $match->status = (
                    $match->stream_url
                    && $match->starts_at
                    && $match->starts_at->lte(now('UTC')->addMinutes(15))
                ) ? 'starting_soon' : 'scheduled';
                $match->home_score = null;
                $match->away_score = null;
                $match->live_minute = null;
                $match->ended_at = null;
                $match->finished_at = null;
            } else {
                if (in_array(strtoupper((string) ($fixture['status'] ?? '')), ['LIVE', '1H', '2H', 'HT', 'ET', 'FT', 'AET', 'PENS'], true)) {
                    if (array_key_exists('home_score', $fixture) && $fixture['home_score'] !== null) $match->home_score = (int) $fixture['home_score'];
                    if (array_key_exists('away_score', $fixture) && $fixture['away_score'] !== null) $match->away_score = (int) $fixture['away_score'];
                }

                $status = strtoupper((string) ($fixture['status'] ?? ''));
                $match->status = match ($status) {
                    'FT', 'AET', 'PENS' => 'finished',
                    'LIVE', '1H', '2H', 'HT', 'ET' => 'live',
                    'SCHEDULED' => 'scheduled',
                    default => $match->status,
                };
            }

            $match->save();
            $linked++;
            $this->info("Linked match {$match->id} => SportAPI fixture {$fixtureId}");
        }
        return $linked;
    }

    /**
     * حفظ اسم البطولة وشعارها وبلدها اعتماداً على Fixture مؤكد من API-Football.
     * البطولات المحلية تعرض علم الدولة، أما البطولات الدولية فتعرض شعار البطولة.
     */
    private function saveCompetitionMetadata(MatchGame $match, array $fixture): void
    {
        $league = $fixture['league'] ?? [];

        $leagueName = trim((string) ($league['name'] ?? ''));
        $leagueCountry = trim((string) ($league['country'] ?? ''));
        $leagueLogo = $league['logo'] ?? null;
        $countryFlag = $league['flag'] ?? null;

        if ($leagueName === '') {
            return;
        }

        $homeCountry = trim((string) ($match->homeTeam?->country ?? ''));
        $awayCountry = trim((string) ($match->awayTeam?->country ?? ''));

        $normalizeCountry = static function (string $country): string {
            return mb_strtolower(trim(\Illuminate\Support\Str::ascii($country)));
        };

        $homeCountryKey = $normalizeCountry($homeCountry);
        $awayCountryKey = $normalizeCountry($awayCountry);
        $leagueCountryKey = $normalizeCountry($leagueCountry);

        $knownInternationalCountries = [
            'world',
            'international',
            'europe',
            'asia',
            'africa',
            'south america',
            'north america',
            'oceania',
        ];

        $teamsFromDifferentCountries = $homeCountryKey !== '' &&
            $awayCountryKey !== '' &&
            $homeCountryKey !== $awayCountryKey;

        $isInternational = in_array(
            $leagueCountryKey,
            $knownInternationalCountries,
            true
        ) || $teamsFromDifferentCountries;

        $competitionType = $isInternational ? 'international' : 'domestic';

        $competition = $match->competition;

        $values = [
            'name' => $leagueName,
            'country' => $leagueCountry !== '' ? $leagueCountry : ($competition?->country),
            'country_flag' => $countryFlag ?: ($competition?->country_flag),
            'competition_type' => $competitionType,
            'logo' => $leagueLogo ?: ($competition?->logo),
        ];

        if (!$competition) {
            $competition = Competition::create($values);
            $match->competition_id = $competition->id;
            $match->setRelation('competition', $competition);
        } else {
            $competition->update($values);
            $match->setRelation('competition', $competition);
        }
    }

    /**
     * إنهاء المباريات التي بقيت Live دون API fixture.
     *
     * نعتمد 145 دقيقة من وقت البداية كحد احتياطي لتغطية الوقت الأصلي
     * والاستراحة والوقت الإضافي والتوقفات، دون استهلاك API Requests.
     */
    /**
     * إزالة روابط البث القديمة من جميع المباريات المنتهية.
     */
    private function clearFinishedMatchStreams(): int
    {
        return MatchGame::where('status', 'finished')
            ->whereNotNull('stream_url')
            ->where(function ($query) {
                // Legacy finished matches without ended_at are cleared immediately.
                $query->whereNull('ended_at')
                    ->orWhere('ended_at', '<=', now()->subMinutes(15));
            })
            ->update([
                'stream_url' => null,
                'updated_at' => now(),
            ]);
    }

    /**
     * مزامنة نتائج وحالات مباريات اليوم والأمس.
     */
    private function syncFixtureResults(ApiFootballService $api): int
    {
        $timezone = 'Africa/Casablanca';

        $today = now($timezone)->toDateString();

        $yesterday = now($timezone)
            ->subDay()
            ->toDateString();

        $matches = MatchGame::whereNotNull('api_fixture_id')
            ->where(function ($query) {
                $query->whereIn('status', ['scheduled', 'live'])
                    ->orWhere(function ($q) {
                        $q->where('status', 'finished')
                            ->where(function ($scoreQuery) {
                                $scoreQuery->whereNull('home_score')
                                    ->orWhereNull('away_score');
                            });
                    });
            })
            ->get();

        $matches = $matches->filter(
            function ($match) use ($today, $yesterday, $timezone) {
                if (!$match->starts_at) {
                    return false;
                }

                $date = $match->starts_at->copy()
                    ->timezone($timezone)
                    ->toDateString();

                return in_array(
                    $date,
                    [$today, $yesterday],
                    true
                );
            }
        );

        $matchesByFixture = $matches->keyBy(
            fn ($match) => (int) $match->api_fixture_id
        );

        $dates = $matches
            ->map(
                fn ($match) => $match->starts_at->copy()
                    ->timezone($timezone)
                    ->toDateString()
            )
            ->unique()
            ->values();

        $updated = 0;

        foreach ($dates as $date) {
            $fixtures = $api->getFreshFixturesByDate($date);

            foreach ($fixtures as $fixture) {
                $fixtureId = $fixture['fixture']['id'] ?? null;

                if (
                    !$fixtureId ||
                    !$matchesByFixture->has((int) $fixtureId)
                ) {
                    continue;
                }

                $match = $matchesByFixture->get((int) $fixtureId);

                $homeApiTeamId = (int) data_get($fixture, 'teams.home.id', 0);
                $awayApiTeamId = (int) data_get($fixture, 'teams.away.id', 0);
                if ($homeApiTeamId > 0) $match->api_home_team_id = $homeApiTeamId;
                if ($awayApiTeamId > 0) $match->api_away_team_id = $awayApiTeamId;

                // Keep competition name, country, flag and logo in sync for
                // already-linked matches as well as newly linked matches.
                $this->saveCompetitionMetadata($match, $fixture);

                $apiStatus = $fixture['fixture']['status']['short'] ?? null;

                if ($match->status === 'finished') {
                    $newStatus = 'finished';
                } else {
                    $newStatus = match ($apiStatus) {
                        // Only the KoraFor live-data bot may confirm a match as finished.
                        'FT', 'AET', 'PEN' => $match->status,

                        '1H', 'HT', '2H', 'ET', 'BT', 'P', 'LIVE'
                            => 'live',

                        'NS', 'TBD' => 'scheduled',

                        default => $match->status,
                    };
                }

                $homeScore = $fixture['goals']['home'] ?? null;
                $awayScore = $fixture['goals']['away'] ?? null;
                $previousStatus = $match->status;

                // A match starts at 0-0 exactly once when API-Football confirms live.
                if ($previousStatus !== 'live' && $newStatus === 'live') {
                    $match->home_score = 0;
                    $match->away_score = 0;
                }

                $match->status = $newStatus;

                // Never write a score returned before the scheduled kickoff.
                $matchStarted = $match->starts_at && $match->starts_at->lte(now('UTC'));
                if (!$matchStarted || !in_array($newStatus, ['live', 'finished'], true)) {
                    $homeScore = null;
                    $awayScore = null;
                }

                if ($homeScore !== null) {
                    $match->home_score = $homeScore;
                }

                if ($awayScore !== null) {
                    $match->away_score = $awayScore;
                }

                if ($match->isDirty()) {
                    $match->save();

                    $updated++;

                    $this->info(
                        "Updated match {$match->id}: " .
                        "{$match->home_score} - {$match->away_score} " .
                        "({$newStatus})"
                    );
                }
            }
        }

        return $updated;
    }
}