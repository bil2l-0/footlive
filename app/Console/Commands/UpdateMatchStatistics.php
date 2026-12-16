<?php

namespace App\Console\Commands;

use App\Models\MatchGame;
use App\Services\ApiFootballService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class UpdateMatchStatistics extends Command
{
    protected $signature = 'footlive:update-statistics';

    protected $description = 'Smart API-Football statistics updater';

    public function handle(ApiFootballService $api): int
    {
        $this->info('Starting FootLive API-Football manager...');

        try {
            // Stream cleanup depends only on Flashscore's stored status,
            // so it must run even when API-Football keys/quota are unavailable.
            $clearedStreams = $this->clearFinishedMatchStreams();
            if ($clearedStreams > 0) {
                $this->info("Removed {$clearedStreams} finished-match stream URL(s).");
            }

            // التأكد من وجود مفتاح واحد على الأقل.
            if (
                !config('services.api_football.key') &&
                !config('services.api_football.secondary_key')
            ) {
                $this->error('API-Football keys are missing.');

                Log::error('FootLive: API-Football keys are missing.');

                return self::FAILURE;
            }

            // 1. ربط مباريات FootLive مع API-Football باستعمال Fixture ID فقط.
            $linked = 0;

            if ($api->remainingRequests() > 0) {
                $linked = $this->linkMissingFixtures($api);
            }

            // Flashscore owns all core fixture data (score, status, kickoff,
            // teams, competition, referee and venue). API-Football must not
            // overwrite these fields. It is used only for events, lineups
            // and statistics after the fixture has been linked.
            $this->info("Newly linked Admin matches: {$linked}");
            $this->info("Core match data sync from API-Football: disabled (Flashscore owns it).");

            // Do not auto-finish unlinked matches here: Flashscore is the
            // authoritative source for match status.

            // 4. حساب جميع مباريات اليوم (المبرمجة والمباشرة) لتوزيع الحصة عليها.
            $timezone = 'Africa/Casablanca';
            $dayStart = now($timezone)->startOfDay()->utc();
            $dayEnd = now($timezone)->endOfDay()->utc();

            $dailyMatchCount = MatchGame::whereBetween(
                'starts_at',
                [$dayStart, $dayEnd]
            )->count();

            // جلب المباريات المباشرة المرتبطة بالـ API فقط للبيانات الإضافية.
            $liveMatches = MatchGame::where('status', 'live')
                ->whereNotNull('api_fixture_id')
                ->whereBetween('starts_at', [$dayStart, $dayEnd])
                ->get();

            $liveCount = $liveMatches->count();
            $interval = $this->getDailyMatchUpdateInterval($dailyMatchCount, 35);
            $eventsInterval = $this->getDailyMatchUpdateInterval($liveCount, 35);

            $quotaDate = now('UTC')->toDateString();
            $quotaExpiry = now('UTC')->endOfDay();

            // Budgets leave room for fixture linking and protect the free quota.
            $statsBudgetKey = "api_football_statistics_daily_{$quotaDate}";
            $eventsBudgetKey = "api_football_events_daily_{$quotaDate}";
            $lineupsBudgetKey = "api_football_lineups_daily_{$quotaDate}";

            Cache::add($statsBudgetKey, 0, $quotaExpiry);
            Cache::add($eventsBudgetKey, 0, $quotaExpiry);
            Cache::add($lineupsBudgetKey, 0, $quotaExpiry);

            $this->info("All matches today: {$dailyMatchCount}");
            $this->info("Live matches with API fixture: {$liveCount}");
            $this->info("Statistics interval: {$interval} minutes");
            $this->info('Daily budgets: 35 statistics, 35 events, 20 lineups.');

            // Statistics are fairly distributed: matches never updated are
            // processed before those that already consumed today's allowance.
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

            // Events (goals, own goals, penalties, cards and substitutions)
            // have their own round-robin order and 15-minute response cache.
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

                Cache::put(
                    $eventsLastRefreshKey,
                    now()->timestamp,
                    now()->addHours(24)
                );

                if ($events === null) {
                    $this->warn("Events unavailable for fixture {$fixtureId}.");
                }
            }

            // Lineups can appear before kickoff. Query both scheduled and live
            // fixtures in a narrow window and rotate fairly within the quota.
            $lineupMatches = MatchGame::whereIn('status', ['scheduled', 'live'])
                ->whereNotNull('api_fixture_id')
                ->whereBetween('starts_at', [
                    now('UTC')->subHours(2),
                    now('UTC')->addMinutes(90),
                ])
                ->get();

            $lineupsInterval = $this->getDailyMatchUpdateInterval($lineupMatches->count(), 20);
            $lineupMatches = $lineupMatches->sortBy(fn (MatchGame $match) => (int) Cache::get(
                "api_football_lineups_last_refresh_{$match->api_fixture_id}",
                0
            ))->values();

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

                if ($fixtureId <= 0 || !$lineupsDue || Cache::has($lineupsKey)) continue;

                Cache::increment($lineupsBudgetKey);
                $this->line("Checking lineups for fixture {$fixtureId}.");
                $lineups = $api->refreshLineups($fixtureId);

                Cache::put(
                    $lineupsLastRefreshKey,
                    now()->timestamp,
                    now()->addHours(24)
                );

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
     * نخصصو 35 Request للإحصائيات، و35 للأحداث، و20 للتشكيلات، ونحتافظو بالباقي للربط.
     * كنحسبو 120 دقيقة تقريباً لكل مباراة (90 دقيقة + التوقفات).
     */
    private function getDailyMatchUpdateInterval(int $dailyMatchCount, int $budget = 35): int
    {
        if ($dailyMatchCount <= 0) {
            return 5;
        }

        $expectedLiveMinutesPerMatch = 120;
        $updatesPerMatch = intdiv($budget, $dailyMatchCount);

        // When there are more live fixtures than the daily allowance,
        // update a rotating subset each day instead of looping forever.
        if ($updatesPerMatch <= 0) {
            return 1440;
        }

        $minutes = (int) ceil($expectedLiveMinutesPerMatch / $updatesPerMatch);
        return max(5, (int) (ceil($minutes / 5) * 5));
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
            ->whereNull('api_fixture_id')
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

            $fixtureId = $api->findFixtureIdForTeamsOnDate(
                $date,
                $match->homeTeam->name,
                $match->awayTeam->name,
                $match->competition?->name
            );

            if ($fixtureId) {
                $match->update([
                    'api_fixture_id' => $fixtureId,
                ]);

                $linked++;

                $this->info(
                    "Linked Admin match {$match->id} => fixture {$fixtureId}"
                );
            }
        }

        return $linked;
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


}
