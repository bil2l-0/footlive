<?php

namespace App\\Console\\Commands;

use App\\Models\\PendingMatch;
use App\\Services\\ApiFootballService;
use Illuminate\\Console\\Command;
use Throwable;

class ImportApiFootballFixtures extends Command
{
    protected $signature = 'footlive:import-api-fixtures';

    protected $description = 'Enrich pending Tvsiir matches with competition metadata from API-Football';

    public function handle(ApiFootballService $api): int
    {
        $pendingMatches = PendingMatch::where('review_status', 'pending')
            ->where(function ($query) {
                $query->whereNull('competition_logo')
                    ->orWhereNull('competition_name')
                    ->orWhereNull('raw_data');
            })
            ->orderBy('starts_at')
            ->get();

        $updated = 0;
        $unmatched = 0;

        foreach ($pendingMatches as $pendingMatch) {
            if (!$pendingMatch->starts_at || $api->remainingRequests() <= 0) {
                break;
            }

            try {
                $date = $pendingMatch->starts_at
                    ->copy()
                    ->timezone('Africa/Casablanca')
                    ->toDateString();

                $fixture = $api->findFixtureForTeamsOnDate(
                    $date,
                    $pendingMatch->home_team_name,
                    $pendingMatch->away_team_name,
                    $pendingMatch->competition_name
                );

                if (!$fixture) {
                    $unmatched++;
                    continue;
                }

                $league = data_get($fixture, 'league', []);
                $fixtureId = (int) data_get($fixture, 'fixture.id', 0);
                $name = trim((string) ($league['name'] ?? ''));

                if ($fixtureId <= 0 || $name === '') {
                    $unmatched++;
                    continue;
                }

                $country = trim((string) ($league['country'] ?? ''));
                $internationalCountries = [
                    '', 'world', 'international', 'europe', 'asia',
                    'africa', 'south america', 'north america', 'oceania',
                ];
                $type = in_array(strtolower($country), $internationalCountries, true)
                    ? 'international'
                    : 'domestic';

                $rawData = is_array($pendingMatch->raw_data)
                    ? $pendingMatch->raw_data
                    : [];
                $rawData['api_competition'] = [
                    'fixture_id' => $fixtureId,
                    'name' => $name,
                    'logo' => $league['logo'] ?? null,
                    'country' => $league['country'] ?? null,
                    'flag' => $league['flag'] ?? null,
                    'competition_type' => $type,
                ];

                $pendingMatch->update([
                    'competition_name' => $name,
                    'competition_source_name' => $pendingMatch->competition_source_name ?: $name,
                    'competition_logo' => $league['logo'] ?? $pendingMatch->competition_logo,
                    'country' => $league['country'] ?? $pendingMatch->country,
                    'country_flag' => $league['flag'] ?? $pendingMatch->country_flag,
                    'competition_type' => $type,
                    'raw_data' => $rawData,
                ]);

                $updated++;
            } catch (Throwable $e) {
                report($e);
                $this->warn('Pending match enrichment failed: ' . $e->getMessage());
            }
        }

        $this->info("Pending matches enriched: {$updated}; unmatched: {$unmatched}.");
        return self::SUCCESS;
    }
}
