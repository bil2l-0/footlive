<?php

namespace App\Console\Commands;

use App\Models\Competition;
use App\Models\MatchGame;
use App\Models\Team;
use App\Services\ApiFootballService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Throwable;

class ImportApiFootballFixtures extends Command
{
    protected $signature = 'footlive:import-api-fixtures';

    protected $description = 'Import all daily API-Football fixtures, including domestic cups and international competitions';

    public function handle(ApiFootballService $api): int
    {
        if ($api->remainingRequests() <= 0) {
            $this->warn('API-Football daily quota exhausted.');
            return self::SUCCESS;
        }

        $timezone = 'Africa/Casablanca';
        $dates = [
            now($timezone)->toDateString(),
            now($timezone)->addDay()->toDateString(),
        ];

        $created = 0;
        $updated = 0;

        foreach ($dates as $date) {
            $fixtures = $api->getFixturesByDate($date);
            $this->info("{$date}: " . count($fixtures) . ' fixtures received.');

            foreach ($fixtures as $fixture) {
                try {
                    $fixtureId = (int) data_get($fixture, 'fixture.id', 0);
                    $homeData = data_get($fixture, 'teams.home', []);
                    $awayData = data_get($fixture, 'teams.away', []);
                    $league = data_get($fixture, 'league', []);
                    $kickoff = data_get($fixture, 'fixture.date');

                    if (
                        $fixtureId <= 0 ||
                        empty($homeData['name']) ||
                        empty($awayData['name']) ||
                        empty($league['name']) ||
                        empty($kickoff)
                    ) {
                        continue;
                    }

                    $home = $this->findOrCreateTeam($homeData, $league);
                    $away = $this->findOrCreateTeam($awayData, $league);
                    $competition = $this->findOrCreateCompetition($league, $home, $away);

                    $startsAt = Carbon::parse($kickoff)->utc();
                    $match = MatchGame::where('api_fixture_id', $fixtureId)->first();

                    // Reuse an existing SirTV/admin match if the teams and kickoff already match.
                    if (!$match) {
                        $match = MatchGame::where('home_team_id', $home->id)
                            ->where('away_team_id', $away->id)
                            ->whereBetween('starts_at', [
                                $startsAt->copy()->subMinutes(20),
                                $startsAt->copy()->addMinutes(20),
                            ])
                            ->first();
                    }

                    $statusCode = strtoupper((string) data_get($fixture, 'fixture.status.short', 'NS'));
                    $status = match ($statusCode) {
                        '1H', 'HT', '2H', 'ET', 'BT', 'P', 'LIVE' => 'live',
                        'FT', 'AET', 'PEN' => 'finished',
                        default => 'scheduled',
                    };

                    $fulltimeHome = data_get($fixture, 'score.fulltime.home');
                    $fulltimeAway = data_get($fixture, 'score.fulltime.away');
                    $goalsHome = data_get($fixture, 'goals.home');
                    $goalsAway = data_get($fixture, 'goals.away');

                    $values = [
                        'competition_id' => $competition->id,
                        'home_team_id' => $home->id,
                        'away_team_id' => $away->id,
                        'starts_at' => $startsAt,
                        'status' => $status,
                        'home_score' => $fulltimeHome ?? $goalsHome,
                        'away_score' => $fulltimeAway ?? $goalsAway,
                        'api_fixture_id' => $fixtureId,
                    ];

                    if ($match) {
                        $match->update($values);
                        $updated++;
                    } else {
                        MatchGame::create($values + [
                            'external_id' => 'api-football-' . $fixtureId,
                        ]);
                        $created++;
                    }
                } catch (Throwable $e) {
                    report($e);
                    $this->warn('Fixture import failed: ' . $e->getMessage());
                }
            }
        }

        $this->info("API-Football fixtures imported. Created: {$created}; updated: {$updated}.");
        return self::SUCCESS;
    }

    private function findOrCreateTeam(array $data, array $league): Team
    {
        $name = trim((string) ($data['name'] ?? ''));
        $team = Team::whereRaw('LOWER(name) = ?', [Str::lower($name)])->first();

        $values = [
            'name' => $name,
            'logo' => $data['logo'] ?? null,
            'country' => $league['country'] ?? null,
        ];

        if ($team) {
            $team->update(array_filter($values, fn ($value) => $value !== null && $value !== ''));
            return $team;
        }

        return Team::create($values);
    }

    private function findOrCreateCompetition(array $league, Team $home, Team $away): Competition
    {
        $name = trim((string) ($league['name'] ?? ''));
        $country = trim((string) ($league['country'] ?? ''));
        $homeCountry = Str::lower(trim((string) $home->country));
        $awayCountry = Str::lower(trim((string) $away->country));
        $leagueCountry = Str::lower($country);

        $internationalCountries = [
            'world', 'international', 'europe', 'asia', 'africa',
            'south america', 'north america', 'oceania',
        ];

        $international = in_array($leagueCountry, $internationalCountries, true)
            || ($homeCountry !== '' && $awayCountry !== '' && $homeCountry !== $awayCountry);

        $values = [
            'country' => $country !== '' ? $country : null,
            'country_flag' => $league['flag'] ?? null,
            'competition_type' => $international ? 'international' : 'domestic',
            'logo' => $league['logo'] ?? null,
            'is_active' => true,
        ];

        $competition = Competition::whereRaw('LOWER(name) = ?', [Str::lower($name)])
            ->where(function ($query) use ($country) {
                $query->where('country', $country);
                if ($country === '') {
                    $query->orWhereNull('country');
                }
            })
            ->first();

        if ($competition) {
            $competition->update(array_filter($values, fn ($value) => $value !== null && $value !== ''));
            return $competition;
        }

        return Competition::create($values + ['name' => $name]);
    }
}
