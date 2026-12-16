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

            // 1. ربط مباريات Admin مع API-Football.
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

            // جلب المباريات المباشرة المرتبطة بالـ API فقط للتحديث.
            $liveMatches = MatchGame::where('status', 'live')
                ->whereNotNull('api_fixture_id')
                ->whereBetween('starts_at', [$dayStart, $dayEnd])
                ->orderBy('starts_at')
                ->get();

            $liveCount = $liveMatches->count();

            // التوزيع يعتمد على كل مباريات اليوم، وليس عدد المباريات Live حالياً.
            $interval = $this->getDailyMatchUpdateInterval($dailyMatchCount);

            $this->info("All matches today: {$dailyMatchCount}");
            $this->info("Live matches with API fixture: {$liveCount}");
            $this->info("Statistics update interval: {$interval} minutes");

            // 4. تحديث Statistics فقط للمباريات المباشرة.
            foreach ($liveMatches as $match) {
                $fixtureId = (int) $match->api_fixture_id;

                if ($fixtureId <= 0) {
                    continue;
                }

                $lastRefreshKey =
                    "api_football_live_last_refresh_{$fixtureId}";

                // منع تحديث نفس المباراة قبل مرور المدة المحددة.
                $lastRefresh = Cache::get($lastRefreshKey);

                if (
                    $lastRefresh &&
                    (now()->timestamp - (int) $lastRefresh) < ($interval * 60)
                ) {
                    continue;
                }

                // سقف الإحصائيات: 40 Request يومياً، ونحتافظو بالباقي للنتائج والربط ومعلومات البطولات.
                $statsBudgetKey = 'api_football_statistics_daily_' . now('UTC')->toDateString();
                Cache::add($statsBudgetKey, 0, now('UTC')->endOfDay());

                if ((int) Cache::get($statsBudgetKey, 0) >= 40) {
                    $this->warn('Daily statistics budget (40 requests) reached.');
                    break;
                }

                // احترام الحصة العامة المتبقية.
                if ($api->remainingRequests() < 1) {
                    $this->warn("Fixture {$fixtureId} skipped: API quota exhausted.");
                    break;
                }

                // نحجز Request للإحصائيات قبل الإرسال حتى لا نتجاوز السقف اليومي.
                Cache::increment($statsBudgetKey);

                $this->line("Updating statistics for fixture {$fixtureId} (1 request)...");

                $result = $api->refreshStatistics($fixtureId);

                // تسجيل وقت المحاولة حتى لو فشل المصدر، لأن Request استُهلك بالفعل.
                Cache::put(
                    $lastRefreshKey,
                    now()->timestamp,
                    now()->addHours(3)
                );

                if (!empty($result)) {
                    $this->info(
                        "Fixture {$fixtureId} update completed."
                    );
                } else {
                    $this->warn(
                        "Fixture {$fixtureId}: no new data returned."
                    );
                }

                // إذا سالات الحصة، نوقف التحديثات.
                if ($api->remainingRequests() <= 0) {
                    $this->warn('Daily API request quota exhausted.');
                    break;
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
    private function getDailyMatchUpdateInterval(int $dailyMatchCount): int
    {
        if ($dailyMatchCount <= 0) {
            return 5;
        }

        $statisticsBudget = 40;
        $expectedLiveMinutesPerMatch = 120;
        $interval = 5;

        // نختارو أصغر فاصل 5 دقائق كيضمن عدم تجاوز 70 طلباً
        // حتى إلا احتاجات كل مباراة 120 دقيقة من الإحصائيات.
        while (
            $dailyMatchCount *
            (int) ceil($expectedLiveMinutesPerMatch / $interval)
            > $statisticsBudget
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
