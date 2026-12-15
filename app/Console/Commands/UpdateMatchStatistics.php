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

            // 3. حساب جميع مباريات اليوم (المبرمجة والمباشرة) لتوزيع الحصة عليها.
            $timezone = 'Africa/Casablanca';
            $dayStart = now($timezone)->startOfDay()->utc();
            $dayEnd = now($timezone)->endOfDay()->utc();

            $dailyMatchCount = MatchGame::whereIn('status', ['scheduled', 'live'])
                ->whereBetween('starts_at', [$dayStart, $dayEnd])
                ->count();

            // جلب المباريات المباشرة المرتبطة بالـ API فقط للتحديث.
            $liveMatches = MatchGame::where('status', 'live')
                ->whereNotNull('api_fixture_id')
                ->whereBetween('starts_at', [
                    $dayStart->copy()->subHours(3),
                    $dayEnd,
                ])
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

                $statisticsKey = "api_football_statistics_{$fixtureId}";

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

                // سقف الإحصائيات: 70 Request يومياً، ونحتافظو بـ30 للربط ومزامنة النتائج.
                $statsBudgetKey = 'api_football_statistics_daily_' . now('UTC')->toDateString();
                Cache::add($statsBudgetKey, 0, now('UTC')->endOfDay());

                if ((int) Cache::get($statsBudgetKey, 0) >= 70) {
                    $this->warn('Daily statistics budget (70 requests) reached.');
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
     * نخصصو 70 Request للإحصائيات، ونحتافظو بـ30 للربط ومزامنة النتائج.
     * كنحسبو 120 دقيقة تقريباً لكل مباراة (90 دقيقة + التوقفات).
     */
    private function getDailyMatchUpdateInterval(int $dailyMatchCount): int
    {
        if ($dailyMatchCount <= 0) {
            return 5;
        }

        $statisticsBudget = 70;
        $expectedLiveMinutesPerMatch = 120;

        $interval = (int) ceil(
            ($expectedLiveMinutesPerMatch * $dailyMatchCount)
            / $statisticsBudget
        );

        // Scheduler كيخدم كل 5 دقائق، لذلك كنقربو للفوق لمضاعفات 5.
        return max(5, (int) (ceil($interval / 5) * 5));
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
