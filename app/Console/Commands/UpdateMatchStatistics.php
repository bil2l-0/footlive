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

            // 4. Fair daily allocation: count the complete local match schedule,
            // then distribute the remaining API quota evenly across linked fixtures.
            $timezone = 'Africa/Casablanca';
            $dayStart = now($timezone)->startOfDay()->utc();
            $dayEnd = now($timezone)->endOfDay()->utc();

            $dailyMatches = MatchGame::whereBetween('starts_at', [$dayStart, $dayEnd])
                ->orderBy('starts_at')
                ->get();

            $dailyMatchCount = $dailyMatches->count();

            // تشمل المباراة التي بدأ وقتها حتى لو تأخر تحديث status،
            // وكذلك المباراة المنتهية التي لم تُجلب تفاصيلها النهائية بعد.
            $liveMatches = $dailyMatches
                ->filter(function (MatchGame $match) {
                    if ((int) $match->api_fixture_id <= 0 || !$match->starts_at) {
                        return false;
                    }

                    $started = $match->starts_at->lte(now('UTC'));
                    $withinMatchWindow = $match->starts_at->gte(now('UTC')->subHours(4));

                    if ($match->status === 'finished') {
                        $fixtureId = (int) $match->api_fixture_id;
                        return !Cache::has("api_football_statistics_{$fixtureId}") ||
                            !Cache::has("api_football_events_{$fixtureId}");
                    }

                    return $match->status === 'live' || ($started && $withinMatchWindow);
                })
                ->values();

            $remainingForDetails = $api->remainingRequests();

            // Keep a small share available for one-time lineup checks and fixture linking.
            // Reserve the first lineup lookup for every match scheduled today.
            // Empty results are retried on the 15-minute lineup cadence when quota permits.
            $lineupReserve = min($remainingForDetails, $dailyMatchCount);
            $statisticsEventsBudget = max(0, $remainingForDetails - $lineupReserve);

            $interval = $this->getDailyMatchUpdateInterval(
                $dailyMatchCount,
                $statisticsEventsBudget
            );

            $this->info("All matches today: {$dailyMatchCount}");
            $this->info("Live matches with API fixture: {$liveMatches->count()}");
            $this->info("Requests remaining before match details: {$remainingForDetails}");
            $this->info("Fair statistics/events interval: {$interval} minutes");
            $this->info("Requests reserved for one-time lineup checks: {$lineupReserve}");

            // Each live fixture receives one request per turn. Alternate between
            // statistics and events according to which dataset was refreshed longest ago.
            // Sorting by oldest refresh time prevents the same fixtures taking priority.
            $detailsRequestsMade = 0;
            $maxDetailsRequestsPerRun = 4;

            $liveMatches = $liveMatches->sortBy(function (MatchGame $match) {
                $fixtureId = (int) $match->api_fixture_id;
                $statsAt = (int) Cache::get("api_football_live_last_refresh_{$fixtureId}", 0);
                $eventsAt = (int) Cache::get("api_football_events_last_refresh_{$fixtureId}", 0);
                return min($statsAt, $eventsAt);
            })->values();

            foreach ($liveMatches as $match) {
                if (
                    $api->remainingRequests() <= 0 ||
                    $detailsRequestsMade >= $statisticsEventsBudget ||
                    $detailsRequestsMade >= $maxDetailsRequestsPerRun
                ) {
                    break;
                }

                $fixtureId = (int) $match->api_fixture_id;
                if ($fixtureId <= 0) {
                    continue;
                }

                $statsLastKey = "api_football_live_last_refresh_{$fixtureId}";
                $eventsLastKey = "api_football_events_last_refresh_{$fixtureId}";
                $statsLast = (int) Cache::get($statsLastKey, 0);
                $eventsLast = (int) Cache::get($eventsLastKey, 0);

                // Refresh the least recently updated endpoint first.
                $endpoint = $statsLast <= $eventsLast ? 'statistics' : 'events';
                $lastKey = $endpoint === 'statistics' ? $statsLastKey : $eventsLastKey;
                $lastAt = (int) Cache::get($lastKey, 0);

                if ($lastAt && (now()->timestamp - $lastAt) < ($interval * 60)) {
                    continue;
                }

                $this->line("Refreshing {$endpoint} for fixture {$fixtureId}.");

                if ($endpoint === 'statistics') {
                    $data = $api->refreshStatistics($fixtureId);
                } else {
                    $data = $api->refreshEvents($fixtureId, $interval);
                }

                // Record attempted checks as well, so an unavailable endpoint
                // does not consume the whole quota through repeated retries.
                Cache::put($lastKey, now()->timestamp, now()->addHours(24));
                $detailsRequestsMade++;

                if ($data === null) {
                    $this->warn(ucfirst($endpoint) . " unavailable for fixture {$fixtureId}.");
                }
            }

            // التشكيلة: API-Football لا يرسل موعداً ثابتاً لنشرها داخل endpoint.
            // لذلك نبدأ الفحص قبل المباراة بثلاث ساعات، ونكرر كل 15 دقيقة فقط
            // إلى غاية 90 دقيقة بعد البداية. عند ظهورها تُحفظ 30 يوماً ولا نطلبها مجدداً.
            // نضم مباريات اليوم وما يليها خلال 12 ساعة حتى لا نفوت المباريات المتأخرة.
            $lineupWindowStart = now('UTC')->copy()->subHours(3);
            $lineupWindowEnd = now('UTC')->copy()->addHours(12);

            $lineupMatches = MatchGame::whereNotNull('api_fixture_id')
                ->whereBetween('starts_at', [$lineupWindowStart, $lineupWindowEnd])
                ->orderBy('starts_at')
                ->get()
                ->filter(function (MatchGame $match) {
                    return (int) $match->api_fixture_id > 0 &&
                        $match->starts_at &&
                        $match->starts_at->gte(now('UTC')->subMinutes(90));
                })
                ->sortBy(fn (MatchGame $match) => (int) Cache::get(
                    "api_football_lineups_last_refresh_{$match->api_fixture_id}",
                    0
                ))
                ->values();

            // فحص تشكيلة واحدة في كل تشغيل، مع أولوية المباريات التي لم تُفحص بعد.
            // المجدول يشتغل دورياً؛ هذا يمنع استهلاك حصة الإحصائيات والأحداث.
            foreach ($lineupMatches as $match) {
                if ($api->remainingRequests() <= 0) {
                    break;
                }

                $fixtureId = (int) $match->api_fixture_id;
                $lineupsKey = "api_football_lineups_{$fixtureId}";
                $lastKey = "api_football_lineups_last_refresh_{$fixtureId}";

                if (Cache::has($lineupsKey)) {
                    continue;
                }

                $lastAt = (int) Cache::get($lastKey, 0);
                if ($lastAt && (now()->timestamp - $lastAt) < 15 * 60) {
                    continue;
                }

                $this->line("Checking published lineups for fixture {$fixtureId}.");
                $lineups = $api->refreshLineups($fixtureId);
                Cache::put($lastKey, now()->timestamp, now()->addDays(2));

                if ($lineups === null) {
                    $this->warn("Lineups not available yet for fixture {$fixtureId}.");
                } elseif (!empty($lineups)) {
                    $this->info("Lineups published and saved for fixture {$fixtureId}.");
                }

                break;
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
     * Dynamic fair interval based on the complete daily fixture count and
     * the actual remaining request budget. Each fixture alternates between
     * one statistics request and one events request per turn.
     */
    private function getDailyMatchUpdateInterval(int $dailyMatchCount, int $budget): int
    {
        if ($dailyMatchCount <= 0 || $budget <= 0) {
            return 120;
        }

        // Two endpoint checks per match over an expected 120-minute match.
        $rawInterval = (int) ceil((240 * $dailyMatchCount) / $budget);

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
