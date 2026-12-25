<?php

namespace App\Console\Commands;

use App\Models\MatchGame;
use App\Services\ApiFootballService;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;

class RefreshExistingTeamLogos extends Command
{
    protected $signature = 'footlive:refresh-team-logos {--limit=20 : Maximum fixtures to inspect in this run}';
    protected $description = 'Upgrade existing team crests using verified API-Football fixture data';

    public function handle(ApiFootballService $api): int
    {
        if ($api->remainingRequests() <= 0) {
            $this->warn('Skipped: API-Football is disabled, has no configured keys, or its daily quota is exhausted.');
            return self::SUCCESS;
        }

        $matches = MatchGame::with(['homeTeam', 'awayTeam'])
            ->whereNotNull('api_fixture_id')
            ->where('api_fixture_id', '>', 0)
            ->orderBy('id')
            ->get();

        $fixtures = [];
        foreach ($matches as $match) {
            $home = $match->homeTeam;
            $away = $match->awayTeam;

            if (!$home || !$away) {
                continue;
            }

            if ($this->isOfficialApiLogo($home->logo) && $this->isOfficialApiLogo($away->logo)) {
                continue;
            }

            $fixtureId = (int) $match->api_fixture_id;
            if (Cache::has("footlive_team_logo_refresh_skip_{$fixtureId}")) {
                continue;
            }
            $fixtures[$fixtureId] ??= $match;
        }

        $limit = max(1, min(100, (int) $this->option('limit')));
        $fixtures = array_slice($fixtures, 0, $limit, true);

        $checked = 0;
        $updated = 0;
        $unmatched = 0;

        foreach ($fixtures as $fixtureId => $match) {
            if (Cache::has("footlive_team_logo_refresh_skip_{$fixtureId}")) {
                continue;
            }

            if ($api->remainingRequests() <= 0) {
                $this->warn('Stopped: API-Football daily quota is exhausted.');
                break;
            }

            $teams = $api->getFixtureTeams((int) $fixtureId);
            $apiHomeName = (string) data_get($teams, 'home.name', '');
            $apiAwayName = (string) data_get($teams, 'away.name', '');
            $apiHomeLogo = data_get($teams, 'home.logo');
            $apiAwayLogo = data_get($teams, 'away.logo');

            if (!$apiHomeName || !$apiAwayName || !$apiHomeLogo || !$apiAwayLogo) {
                Cache::put("footlive_team_logo_refresh_skip_{$fixtureId}", true, now()->addHours(6));
                $unmatched++;
                continue;
            }

            $sameOrder = $this->sameTeam($match->homeTeam->name, $apiHomeName)
                && $this->sameTeam($match->awayTeam->name, $apiAwayName);
            $reversedOrder = $this->sameTeam($match->homeTeam->name, $apiAwayName)
                && $this->sameTeam($match->awayTeam->name, $apiHomeName);

            if (!$sameOrder && !$reversedOrder) {
                Cache::put("footlive_team_logo_refresh_skip_{$fixtureId}", true, now()->addDays(30));
                $unmatched++;
                Log::warning('Existing team-logo refresh skipped: fixture team identity mismatch', [
                    'match_id' => $match->id,
                    'fixture_id' => $fixtureId,
                    'database_home' => $match->homeTeam->name,
                    'database_away' => $match->awayTeam->name,
                    'api_home' => $apiHomeName,
                    'api_away' => $apiAwayName,
                ]);
                continue;
            }

            $homeLogo = $sameOrder ? $apiHomeLogo : $apiAwayLogo;
            $awayLogo = $sameOrder ? $apiAwayLogo : $apiHomeLogo;

            if (!$this->isOfficialApiLogo($match->homeTeam->logo) && $this->isOfficialApiLogo($homeLogo)) {
                $match->homeTeam->update(['logo' => $homeLogo]);
                $updated++;
            }

            if (!$this->isOfficialApiLogo($match->awayTeam->logo) && $this->isOfficialApiLogo($awayLogo)) {
                $match->awayTeam->update(['logo' => $awayLogo]);
                $updated++;
            }

            $checked++;
            $this->line("Checked fixture {$fixtureId}: {$match->homeTeam->name} vs {$match->awayTeam->name}");
        }

        Log::info('Existing team-logo refresh completed', [
            'fixtures_checked' => $checked,
            'team_logos_updated' => $updated,
            'unmatched_fixtures' => $unmatched,
            'remaining_requests' => $api->remainingRequests(),
        ]);

        $this->info("Finished: {$checked} fixtures checked; {$updated} team logos upgraded; {$unmatched} fixtures skipped.");
        return self::SUCCESS;
    }

    private function isOfficialApiLogo(?string $url): bool
    {
        $host = strtolower((string) parse_url((string) $url, PHP_URL_HOST));

        return $host === 'media.api-sports.io'
            || str_ends_with($host, '.api-sports.io');
    }

    private function sameTeam(string $databaseName, string $apiName): bool
    {
        $normalize = static function (string $name): string {
            $name = strtolower(preg_replace('/[^a-z0-9]+/i', '', Str::ascii($name)) ?? '');

            $aliases = [
                'brightonandhovealbion' => 'brighton',
                'sunderlandafc' => 'sunderland',
                'evertonfc' => 'everton',
                'fulhamfc' => 'fulham',
                'ipswichtown' => 'ipswich',
                'ipswichtownfc' => 'ipswich',
                'manchestercityfc' => 'manchestercity',
                'realmadridcf' => 'realmadrid',
            ];

            return $aliases[$name] ?? preg_replace('/(footballclub|fc|afc|cf|sc)$/', '', $name);
        };

        $database = $normalize($databaseName);
        $api = $normalize($apiName);

        return $database !== '' && $api !== '' && $database === $api;
    }
}
