<?php

namespace App\Console\Commands;

use App\Models\PendingMatch;
use App\Services\ApiFootballService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class ImportApiFootballFixtures extends Command
{
    protected $signature = 'footlive:import-api-fixtures';

    protected $description = 'Enrich pending Tvsiir matches with competition metadata from API-Football';

    public function handle(ApiFootballService $api): int
    {
        $pendingMatches = PendingMatch::where('review_status', 'pending')
            ->orderBy('starts_at')
            ->get()
            ->filter(function ($match) {
                $competitionName = (string) $match->competition_name;
                $hasArabicCompetitionName = preg_match(
                    '/[\\x{0600}-\\x{06FF}]/u',
                    $competitionName
                ) === 1;

                return !$match->competition_logo
                    || !$match->competition_name
                    || !$match->raw_data
                    || $hasArabicCompetitionName;
            })
            ->values();

        $updated = 0;
        $unmatched = 0;

        Log::info('API-Football pending enrichment started', [
            'pending_count' => $pendingMatches->count(),
        ]);

        foreach ($pendingMatches as $pendingMatch) {
            if (!$pendingMatch->starts_at) {
                $unmatched++;
                continue;
            }

            try {
                // Known source competition names can be normalized without an
                // API request. Do this before checking API keys or daily quota.
                $sourceCompetition = $pendingMatch->competition_source_name
                    ?: $pendingMatch->competition_name;
                $mappedCompetition = $api->resolveCompetitionFromSourceName($sourceCompetition);

                $fixture = null;
                $date = $pendingMatch->starts_at
                    ->copy()
                    ->timezone('Africa/Casablanca')
                    ->toDateString();

                try {
                    $remaining = $api->remainingRequests();
                    if ($remaining > 0) {
                        $fixture = $api->findFixtureForTeamsOnDate(
                            $date,
                            $pendingMatch->home_team_name,
                            $pendingMatch->away_team_name,
                            $mappedCompetition['name'] ?? $sourceCompetition
                        );
                    } else {
                        Log::warning('API-Football fixture lookup skipped; applying source competition mapping only', [
                            'pending_id' => $pendingMatch->id,
                            'external_id' => $pendingMatch->external_id,
                        ]);
                    }
                } catch (Throwable $quotaError) {
                    Log::warning('API-Football quota check failed; applying source competition mapping only', [
                        'pending_id' => $pendingMatch->id,
                        'external_id' => $pendingMatch->external_id,
                        'message' => $quotaError->getMessage(),
                    ]);
                }

                $league = data_get($fixture, 'league', []);
                $fixtureId = (int) data_get($fixture, 'fixture.id', 0);
                $expectedCompetition = $mappedCompetition['name'] ?? null;
                $verifiedFixture = $fixtureId > 0
                    && !empty($league['name'])
                    && (
                        !$expectedCompetition
                        || $api->normalizeCompetitionIdentityForImport($league['name'])
                            === $api->normalizeCompetitionIdentityForImport($expectedCompetition)
                    );
                $name = trim((string) (
                    ($verifiedFixture ? ($league['name'] ?? null) : null)
                    ?? $mappedCompetition['name']
                    ?? $pendingMatch->competition_name
                    ?? ''
                ));

                if ($name === '') {
                    $unmatched++;
                    Log::warning('API-Football fixture and competition mapping not found', [
                        'pending_id' => $pendingMatch->id,
                        'external_id' => $pendingMatch->external_id,
                        'date' => $date,
                        'home' => $pendingMatch->home_team_name,
                        'away' => $pendingMatch->away_team_name,
                        'source_competition' => $sourceCompetition,
                    ]);
                    continue;
                }

                $country = trim((string) (
                    ($verifiedFixture ? ($league['country'] ?? null) : null)
                    ?? $mappedCompetition['country']
                    ?? $pendingMatch->country
                    ?? ''
                ));
                $flag = ($verifiedFixture ? ($league['flag'] ?? null) : null)
                    ?? $mappedCompetition['flag']
                    ?? $pendingMatch->country_flag;
                $internationalCountries = [
                    '', 'world', 'international', 'europe', 'asia',
                    'africa', 'south america', 'north america', 'oceania',
                ];
                $type = $mappedCompetition['competition_type']
                    ?? (in_array(strtolower($country), $internationalCountries, true)
                        ? 'international'
                        : 'domestic');

                $rawData = is_array($pendingMatch->raw_data)
                    ? $pendingMatch->raw_data
                    : [];
                $verifiedLogo = $verifiedFixture ? ($league['logo'] ?? null) : null;

                $rawData['api_competition'] = [
                    'fixture_id' => $verifiedFixture ? $fixtureId : null,
                    'name' => $name,
                    'logo' => $verifiedLogo ?: ($mappedCompetition['logo'] ?? null) ?: $pendingMatch->competition_logo,
                    'country' => $country ?: null,
                    'flag' => $flag,
                    'competition_type' => $type,
                ];

                $pendingMatch->update([
                    'competition_name' => $name,
                    'competition_source_name' => $pendingMatch->competition_source_name ?: $name,
                    'competition_logo' => $verifiedLogo ?: ($mappedCompetition['logo'] ?? null) ?: $pendingMatch->competition_logo,
                    'country' => $country ?: $pendingMatch->country,
                    'country_flag' => $flag,
                    'competition_type' => $type,
                    'raw_data' => $rawData,
                ]);

                $updated++;
                Log::info('API-Football enriched pending Tvsiir match', [
                    'pending_id' => $pendingMatch->id,
                    'external_id' => $pendingMatch->external_id,
                    'fixture_id' => $fixtureId,
                    'competition' => $name,
                    'competition_logo' => $league['logo'] ?? null,
                ]);
            } catch (Throwable $e) {
                report($e);
                Log::error('Pending match enrichment failed', [
                    'pending_id' => $pendingMatch->id,
                    'external_id' => $pendingMatch->external_id,
                    'message' => $e->getMessage(),
                ]);
                $this->warn('Pending match enrichment failed: ' . $e->getMessage());
            }
        }

        Log::info('API-Football pending enrichment finished', [
            'updated' => $updated,
            'unmatched' => $unmatched,
        ]);

        $this->info("Pending matches enriched: {$updated}; unmatched: {$unmatched}.");
        return self::SUCCESS;
    }
}
