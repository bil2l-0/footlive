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

            // 3. جلب المباريات المباشرة المرتبطة بالـ API.
            $liveMatches = MatchGame::where('status', 'live')
                ->whereNotNull('api_fixture_id')
                ->orderBy('starts_at')
                ->get();

            $liveCount = $liveMatches->count();

            // حساب مدة التحديث حسب عدد المباريات المباشرة.
            $interval = $this->getLiveUpdateInterval($liveCount);

            $this->info("Live matches: {$liveCount}");
            $this->info("Live update interval: {$interval} minutes");

            // 4. تحديث Statistics و Events.
            foreach ($liveMatches as $match) {
                $fixtureId = (int) $match->api_fixture_id;

                if ($fixtureId <= 0) {
                    continue;
                }

                $statisticsKey = "api_football_statistics_{$fixtureId}";
                $eventsKey = "api_football_events_{$fixtureId}";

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

                // حساب عدد الطلبات المطلوبة.
                $requiredRequests = 0;

                if (!Cache::has($statisticsKey)) {
                    $requiredRequests++;
                }

                if (!Cache::has($eventsKey)) {
                    $requiredRequests++;
                }

                // إذا كانت البيانات موجودة في Cache فلا داعي للطلب.
                if ($requiredRequests === 0) {
                    continue;
                }

                // احترام الحصة اليومية المتبقية.
                if ($api->remainingRequests() < $requiredRequests) {
                    $this->warn(
                        "Fixture {$fixtureId} skipped: needs " .
                        "{$requiredRequests} requests, only " .
                        "{$api->remainingRequests()} remaining."
                    );

                    continue;
                }

                $this->line(
                    "Updating fixture {$fixtureId} " .
                    "({$requiredRequests} requests)..."
                );

                // تحديث الإحصائيات والأحداث فقط، بدون التشكيلة.
                $result = $api->refreshFixtureData(
                    $fixtureId,
                    false
                );

                // تسجيل وقت المحاولة لمنع تكرارها كل 5 دقائق.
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
     * حساب المدة بين تحديثات المباريات المباشرة.
     *
     * كل مباراة تحتاج جوج Requests:
     * Statistics + Events.
     */
    private function getLiveUpdateInterval(int $liveCount): int
    {
        if ($liveCount <= 0) {
            return 15;
        }

        $requestsPerMatch = 2;
        $matchDurationMinutes = 90;
        $dailyRequestBudget = 200;

        $interval = (int) ceil(
            (
                $matchDurationMinutes *
                $liveCount *
                $requestsPerMatch
            ) / $dailyRequestBudget
        );

        // Cache ديال Statistics و Events مدته 15 دقيقة.
        return max(15, $interval);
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
