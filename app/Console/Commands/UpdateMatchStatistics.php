<?php

namespace App\Console\Commands;

use App\Models\Competition;
use App\Models\MatchGame;
use App\Services\ApiFootballService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class UpdateMatchStatistics extends Command
{
    protected $signature = 'footlive:update-statistics';

    protected $description = 'API-Football match results, statistics, events and lineups updater';

    public function handle(ApiFootballService $api): int
    {
        $this->info('Starting FootLive API-Football manager...');

        try {
            // التأكد من وجود مفتاح واحد على الأقل.
            if (
                !config('services.api_football.key') &&
                !config('services.api_football.secondary_key')
            ) {
                $this->error('API-Football keys are missing.');

                Log::error('FootLive: API-Football keys are missing.');

                return self::FAILURE;
            }

            // 1. ربط مباريات Admin مع API-Football.
            $linked = 0;

            if ($api->remainingRequests() > 0) {
                $linked = $this->linkMissingFixtures($api);
            }

            // 2. مزامنة النتائج والحالات لمباريات اليوم والأمس.
            $synced = 0;

            if ($api->remainingRequests() > 0) {
                $synced = $this->syncFixtureResults($api);
            }

            $this->info("Newly linked Admin matches: {$linked}");
            $this->info("Matches with updated results/status: {$synced}");

            // 3. إنهاء المباريات المباشرة غير المرتبطة بالـ API بعد مدة اللعب القصوى.
            // هذا الفحص محلي ولا يستهلك أي API Requests.
            $autoFinished = $this->finishUnlinkedOverdueMatches();

            // Clean up old finished matches that still have a saved player URL.
            $clearedFinishedStreams = $this->clearFinishedMatchStreams();

            $this->info("Unlinked overdue live matches marked finished: {$autoFinished}");
            $this->info("Finished-match stream URLs cleared: {$clearedFinishedStreams}");

            // 4. حساب جميع مباريات اليوم (المبرمجة والمباشرة) لتوزيع الحصة عليها.
            $timezone = 'Africa/Casablanca';
            $dayStart = now($timezone)->startOfDay()->utc();
            $dayEnd = now($timezone)->endOfDay()->utc();

            $dailyMatchCount = MatchGame::whereBetween(
                'starts_at',
                [$dayStart, $dayEnd]
            )->count();

            // جلب المباريات المباشرة المرتبطة بالـ API فقط للتحديث.
            $liveMatches = MatchGame::where('status', 'live')
                ->whereNotNull('api_fixture_id')
                ->whereBetween('starts_at', [$dayStart, $dayEnd])
                ->orderBy('starts_at')
                ->get();

            $liveCount = $liveMatches->count();
            $interval = $this->getDailyMatchUpdateInterval($dailyMatchCount, 35);
            $eventsInterval = $this->getDailyMatchUpdateInterval($liveCount, 35);

            $quotaDate = now('UTC')->toDateString();
            $quotaExpiry = now('UTC')->endOfDay();
            $statsBudgetKey = "api_football_statistics_daily_{$quotaDate}";
            $eventsBudgetKey = "api_football_events_daily_{$quotaDate}";
            $lineupsBudgetKey = "api_football_lineups_daily_{$quotaDate}";

            Cache::add($statsBudgetKey, 0, $quotaExpiry);
            Cache::add($eventsBudgetKey, 0, $quotaExpiry);
            Cache::add($lineupsBudgetKey, 0, $quotaExpiry);

            $this->info("All matches today: {$dailyMatchCount}");
            $this->info("Live matches with API fixture: {$liveCount}");
            $this->info("Statistics interval: {$interval} minutes");
            $this->info("Events interval: {$eventsInterval} minutes");
            $this->info('Daily budgets: 35 statistics, 35 events, 20 lineups.');

            // Refresh live statistics fairly, without exceeding the daily budget.
            $statsMatches = $liveMatches->sortBy(
                fn (MatchGame $match) => (int) Cache::get(
                    "api_football_live_last_refresh_{$match->api_fixture_id}",
                    0
                )
            )->values();

            foreach ($statsMatches as $match) {
                if (
                    (int) Cache::get($statsBudgetKey, 0) >= 35 ||
                    $api->remainingRequests() <= 0
                ) {
                    break;
                }

                $fixtureId = (int) $match->api_fixture_id;
                if ($fixtureId <= 0) continue;

                $lastRefreshKey = "api_football_live_last_refresh_{$fixtureId}";
                $lastRefresh = (int) Cache::get($lastRefreshKey, 0);
                $statsDue = !$lastRefresh ||
                    (now()->timestamp - $lastRefresh) >= ($interval * 60);

                if (!$statsDue) continue;

                Cache::increment($statsBudgetKey);
                $this->line("Refreshing statistics for fixture {$fixtureId}.");
                $stats = $api->refreshStatistics($fixtureId);

                Cache::put($lastRefreshKey, now()->timestamp, now()->addHours(24));

                if ($stats === null) {
                    $this->warn("Statistics unavailable for fixture {$fixtureId}.");
                }
            }

            // Match events are refreshed on their own interval and budget.
            $eventsMatches = $liveMatches->sortBy(
                fn (MatchGame $match) => (int) Cache::get(
                    "api_football_events_last_refresh_{$match->api_fixture_id}",
                    0
                )
            )->values();

            foreach ($eventsMatches as $match) {
                if (
                    (int) Cache::get($eventsBudgetKey, 0) >= 35 ||
                    $api->remainingRequests() <= 0
                ) {
                    break;
                }

                $fixtureId = (int) $match->api_fixture_id;
                $eventsKey = "api_football_events_{$fixtureId}";
                $eventsLastRefreshKey = "api_football_events_last_refresh_{$fixtureId}";
                $eventsLastRefresh = (int) Cache::get($eventsLastRefreshKey, 0);
                $eventsDue = !$eventsLastRefresh ||
                    (now()->timestamp - $eventsLastRefresh) >= ($eventsInterval * 60);

                if (
                    $fixtureId <= 0 ||
                    !$eventsDue ||
                    Cache::has($eventsKey)
                ) {
                    continue;
                }

                Cache::increment($eventsBudgetKey);
                $this->line("Refreshing events for fixture {$fixtureId}.");
                $events = $api->refreshEvents($fixtureId, $eventsInterval);

                Cache::put($eventsLastRefreshKey, now()->timestamp, now()->addHours(24));

                if ($events === null) {
                    $this->warn("Events unavailable for fixture {$fixtureId}.");
                }
            }

            // Request lineups before kickoff and during the early match window.
            $lineupMatches = MatchGame::whereIn('status', ['scheduled', 'live'])
                ->whereNotNull('api_fixture_id')
                ->whereBetween('starts_at', [
                    now('UTC')->subHours(2),
                    now('UTC')->addMinutes(90),
                ])
                ->get();

            $lineupsInterval = $this->getDailyMatchUpdateInterval($lineupMatches->count(), 20);
            $lineupMatches = $lineupMatches->sortBy(
                fn (MatchGame $match) => (int) Cache::get(
                    "api_football_lineups_last_refresh_{$match->api_fixture_id}",
                    0
                )
            )->values();

            foreach ($lineupMatches as $match) {
                if (
                    (int) Cache::get($lineupsBudgetKey, 0) >= 20 ||
                    $api->remainingRequests() <= 0
                ) {
                    break;
                }

                $fixtureId = (int) $match->api_fixture_id;
                $lineupsKey = "api_football_lineups_{$fixtureId}";
                $lineupsLastRefreshKey = "api_football_lineups_last_refresh_{$fixtureId}";
                $lineupsLastRefresh = (int) Cache::get($lineupsLastRefreshKey, 0);
                $lineupsDue = !$lineupsLastRefresh ||
                    (now()->timestamp - $lineupsLastRefresh) >= ($lineupsInterval * 60);

                if ($fixtureId <= 0 || !$lineupsDue || Cache::has($lineupsKey)) {
                    continue;
                }

                Cache::increment($lineupsBudgetKey);
                $this->line("Checking lineups for fixture {$fixtureId}.");
                $lineups = $api->refreshLineups($fixtureId);

                Cache::put($lineupsLastRefreshKey, now()->timestamp, now()->addHours(24));

                if ($lineups === null) {
                    $this->warn("Lineups unavailable for fixture {$fixtureId}.");
                }
            }

            $this->newLine();

            $this->info(
                'API requests used today: ' . $api->usedRequests()
            );

            $this->info(
                'API requests remaining: ' . $api->remainingRequests()
            );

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
     * حساب الفاصل اعتماداً على جميع مباريات اليوم.
     * نخصصو 40 Request للإحصائيات، ونحتافظو بـ60 للنتائج والربط ومعلومات البطولات.
     * كنحسبو 120 دقيقة تقريباً لكل مباراة (90 دقيقة + التوقفات).
     */
    private function getDailyMatchUpdateInterval(int $dailyMatchCount, int $budget = 35): int
    {
        if ($dailyMatchCount <= 0) {
            return 5;
        }

        $expectedLiveMinutesPerMatch = 120;
        $interval = 5;

        // Distribute the available daily requests fairly across all matches.
        while (
            $dailyMatchCount *
            (int) ceil($expectedLiveMinutesPerMatch / $interval)
            > $budget
        ) {
            $interval += 5;
        }

        return $interval;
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
                $query->whereNull('api_fixture_id')
                    ->orWhereNull('competition_id')
                    ->orWhereHas('competition', function ($competitionQuery) {
                        $competitionQuery->whereNull('competition_type');
                    });
            })
            ->whereIn('status', ['scheduled', 'live'])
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
    private function finishUnlinkedOverdueMatches(): int
    {
        $cutoff = now('Africa/Casablanca')
            ->subMinutes(145)
            ->utc();

        return MatchGame::where('status', 'live')
            ->whereNull('api_fixture_id')
            ->whereNotNull('starts_at')
            ->where('starts_at', '<=', $cutoff)
            ->update([
                'status' => 'finished',
                'updated_at' => now(),
            ]);
    }

    /**
     * إزالة روابط البث القديمة من جميع المباريات المنتهية.
     */
    private function clearFinishedMatchStreams(): int
    {
        return MatchGame::where('status', 'finished')
            ->whereNotNull('stream_url')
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

                // Keep competition name, country, flag and logo in sync for
                // already-linked matches as well as newly linked matches.
                $this->saveCompetitionMetadata($match, $fixture);

                $apiStatus = $fixture['fixture']['status']['short'] ?? null;

                if ($match->status === 'finished') {
                    $newStatus = 'finished';
                } else {
                    $newStatus = match ($apiStatus) {
                        'FT', 'AET', 'PEN' => 'finished',

                        '1H', 'HT', '2H', 'ET', 'BT', 'P', 'LIVE'
                            => 'live',

                        'NS', 'TBD' => 'scheduled',

                        default => $match->status,
                    };
                }

                $homeScore = $fixture['goals']['home'] ?? null;
                $awayScore = $fixture['goals']['away'] ?? null;

                $match->status = $newStatus;

                // Once API-Football confirms FT/AET/PEN, remove the player URL.
                // This prevents a completed match from continuing to show Live.
                if ($newStatus === 'finished') {
                    $match->stream_url = null;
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
