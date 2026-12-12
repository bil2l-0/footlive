<?php

namespace App\Console\Commands;

use App\Models\MatchGame;
use App\Services\ApiFootballService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Carbon;
use Throwable;

class UpdateMatchStatistics extends Command
{
    protected $signature = 'footlive:update-statistics';

    protected $description = 'Smart API-Football statistics updater';

    public function handle(ApiFootballService $api): int
    {
        $this->info('Starting FootLive API-Football manager...');

        try {
            if (!config('services.api_football.key')) {
                $this->error('API-Football key is missing.');

                Log::error('FootLive: API-Football key is missing.');

                return self::FAILURE;
            }

            // 1. Link matches created in FootLive Admin.
            $linked = $this->linkMissingFixtures($api);

            // 2. Synchronize today's and yesterday's results.
            $synced = $this->syncFixtureResults($api);

            $this->info(
                "Matches with updated results/status: {$synced}"
            );

            // 3. Get linked live matches.
            $liveMatches = MatchGame::where('status', 'live')
                ->whereNotNull('api_fixture_id')
                ->orderBy('starts_at')
                ->get();

            $liveCount = $liveMatches->count();

            $this->info("Live matches: {$liveCount}");
            $this->info("Newly linked matches: {$linked}");

            // 4. Calculate estimated API cost.
            if ($liveCount > 0) {
                $remaining = $api->remainingRequests();

                $cycleCost = 0;

                foreach ($liveMatches as $match) {
                    $fixtureId = (int) $match->api_fixture_id;

                    $lineupKey = "api_football_lineups_{$fixtureId}";

                    // Statistics + events = 2 requests.
                    $matchCost = 2;

                    // Lineups need one extra request if not cached.
                    if (!Cache::has($lineupKey)) {
                        $matchCost++;
                    }

                    $cycleCost += $matchCost;
                }

                $cyclesPerDay = $cycleCost > 0
                    ? intdiv($remaining, $cycleCost)
                    : 0;

                $interval = $cyclesPerDay > 0
                    ? max(15, (int) ceil(1440 / $cyclesPerDay))
                    : 1440;

                $this->info(
                    "Estimated requests per full cycle: {$cycleCost}"
                );

                $this->info(
                    "Dynamic update interval: {$interval} minutes"
                );

                if ($cyclesPerDay === 0) {
                    $this->warn(
                        'Not enough remaining requests for a full live update cycle.'
                    );
                } else {
                    foreach ($liveMatches as $match) {
                        $fixtureId = (int) $match->api_fixture_id;

                        $lastKey = "footlive_last_api_update_{$fixtureId}";

                        $lastUpdate = Cache::get($lastKey);

                        if (
                            $lastUpdate &&
                            now()->diffInMinutes(
                                Carbon::parse($lastUpdate)
                            ) < $interval
                        ) {
                            continue;
                        }

                        $lineupKey = "api_football_lineups_{$fixtureId}";

                        $includeLineups = !Cache::has($lineupKey);

                        // Never start an update without enough quota.
                        $requiredRequests = $includeLineups ? 3 : 2;

                        if (
                            $api->remainingRequests() < $requiredRequests
                        ) {
                            $this->warn(
                                "Skipping fixture {$fixtureId}: insufficient API quota."
                            );

                            continue;
                        }

                        $this->line(
                            "Updating fixture {$fixtureId}..."
                        );

                        $api->refreshFixtureData(
                            $fixtureId,
                            $includeLineups
                        );

                        // Throttle repeated attempts.
                        Cache::put(
                            $lastKey,
                            now()->toDateTimeString(),
                            now()->addDays(2)
                        );
                    }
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

            $this->error(
                'FILE: ' . $e->getFile()
            );

            $this->error(
                'LINE: ' . $e->getLine()
            );

            return self::FAILURE;
        }
    }

    /**
     * Link only matches already created in FootLive.
     */
    private function linkMissingFixtures(
        ApiFootballService $api
    ): int {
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
                $this->warn(
                    'No API requests remaining for fixture linking.'
                );

                break;
            }

            if (
                !$match->homeTeam ||
                !$match->awayTeam ||
                !$match->starts_at
            ) {
                continue;
            }

            $date = $match->starts_at
                ->copy()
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
                    "Linked match {$match->id} => fixture {$fixtureId}"
                );
            }
        }

        return $linked;
    }

    /**
     * Synchronize results and statuses.
     * Never revert a finished match to live or scheduled.
     */
    private function syncFixtureResults(
        ApiFootballService $api
    ): int {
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

        $matches = $matches->filter(function ($match) use (
            $today,
            $yesterday,
            $timezone
        ) {
            if (!$match->starts_at) {
                return false;
            }

            $date = $match->starts_at
                ->copy()
                ->timezone($timezone)
                ->toDateString();

            return in_array($date, [$today, $yesterday], true);
        });

        $matchesByFixture = $matches->keyBy(
            fn ($match) => (int) $match->api_fixture_id
        );

        $dates = $matches
            ->map(fn ($match) => $match->starts_at
                ->copy()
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

                $match = $matchesByFixture->get(
                    (int) $fixtureId
                );

                $apiStatus = $fixture['fixture']['status']['short'] ?? null;

                // A finished match must never return to another status.
                if ($match->status === 'finished') {
                    $newStatus = 'finished';
                } else {
                    $newStatus = match ($apiStatus) {
                        'FT', 'AET', 'PEN' => 'finished',

                        '1H', 'HT', '2H', 'ET', 'BT', 'P', 'LIVE' => 'live',

                        'NS', 'TBD' => 'scheduled',

                        default => $match->status,
                    };
                }

                $homeScore = $fixture['goals']['home'] ?? null;
                $awayScore = $fixture['goals']['away'] ?? null;

                $match->status = $newStatus;

                // Save only real scores received from API.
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
