<?php

namespace App\Console\Commands;

use App\Models\MatchGame;
use App\Services\ApiFootballService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class BackfillEnglishPlayerNames extends Command
{
    protected $signature = 'footlive:backfill-english-player-names {--all : Include all stored matches, not only the recent match window} {--force : Ignore the 15-minute scheduler throttle}';
    protected $description = 'Fetch original English player names from API-Football and preserve them beside KoraFor Arabic names';

    public function handle(ApiFootballService $api): int
    {
        if (!$this->option('force') && !Cache::add('footlive_english_player_names_last_run', true, now()->addMinutes(15))) {
            $this->info('English player-name enrichment skipped; next run is due within 15 minutes.');
            return self::SUCCESS;
        }

        if ($api->remainingRequests() <= 0) {
            $this->warn('API-Football is disabled, has no configured keys, or its daily quota is exhausted.');
            return self::SUCCESS;
        }

        $query = MatchGame::with(['homeTeam', 'awayTeam'])
            ->whereNotNull('api_fixture_id')
            ->where('api_fixture_id', '>', 0)
            ->whereNotNull('korafor_data');

        if (!$this->option('all')) {
            $query->whereBetween('starts_at', [
                now('UTC')->copy()->subHours(48),
                now('UTC')->copy()->addDays(2),
            ]);
        }

        $matches = $query->orderByDesc('starts_at')->get();
        $updated = 0;
        $skipped = 0;

        foreach ($matches as $match) {
            if ($api->remainingRequests() <= 0) {
                $this->warn('Stopped at the API-Football daily request limit.');
                break;
            }

            $payload = $match->korafor_data;
            if (!is_array($payload) || empty(data_get($payload, 'game.members'))) {
                $skipped++;
                continue;
            }

            $game = $payload['game'];
            $members = $game['members'] ?? [];
            $needsNames = false;
            foreach ($members as $identity) {
                $name = trim((string) ($identity['name'] ?? ''));
                if ($name !== '' && empty($identity['name_en']) && preg_match('/[\x{0600}-\x{06FF}]/u', $name)) {
                    $needsNames = true;
                    break;
                }
            }
            if (!$needsNames) {
                $skipped++;
                continue;
            }

            $fixtureId = (int) $match->api_fixture_id;
            if ((int) $match->api_home_team_id <= 0 || (int) $match->api_away_team_id <= 0) {
                $fixtureTeams = $api->getFixtureTeamIds($fixtureId);
                $homeTeamId = (int) data_get($fixtureTeams, 'home.id', 0);
                $awayTeamId = (int) data_get($fixtureTeams, 'away.id', 0);
                if ($homeTeamId > 0) $match->api_home_team_id = $homeTeamId;
                if ($awayTeamId > 0) $match->api_away_team_id = $awayTeamId;
            }
            $apiLineups = $api->refreshLineups($fixtureId);
            if (empty($apiLineups)) {
                $this->line("Match {$match->id}: API-Football lineups not published.");
                continue;
            }

            $normalize = static function ($value): string {
                $value = mb_strtolower(trim((string) $value));
                return preg_replace('/[^a-z0-9]/', '', Str::ascii($value)) ?? '';
            };

            $homeNames = array_filter([
                $match->homeTeam?->name,
                data_get($game, 'homeCompetitor.name'),
            ]);
            $awayNames = array_filter([
                $match->awayTeam?->name,
                data_get($game, 'awayCompetitor.name'),
            ]);
            $homeKeys = array_unique(array_filter(array_map($normalize, $homeNames)));
            $awayKeys = array_unique(array_filter(array_map($normalize, $awayNames)));

            $membersById = [];
            foreach ($members as $memberIndex => $identity) {
                $memberId = (int) ($identity['id'] ?? 0);
                if ($memberId > 0) $membersById[$memberId] = $memberIndex;
            }

            $apiHomeTeamId = (int) ($match->api_home_team_id ?? 0);
            $apiAwayTeamId = (int) ($match->api_away_team_id ?? 0);
            $matchChanged = $match->isDirty('api_home_team_id') || $match->isDirty('api_away_team_id');

            foreach ($apiLineups as $teamLineup) {
                $apiTeamId = (int) data_get($teamLineup, 'team.id', 0);
                $apiTeamName = $normalize(data_get($teamLineup, 'team.name', ''));
                $side = null;

                if ($apiTeamId > 0 && $apiTeamId === $apiHomeTeamId) $side = 'home';
                elseif ($apiTeamId > 0 && $apiTeamId === $apiAwayTeamId) $side = 'away';
                elseif ($apiTeamName !== '' && in_array($apiTeamName, $homeKeys, true)) $side = 'home';
                elseif ($apiTeamName !== '' && in_array($apiTeamName, $awayKeys, true)) $side = 'away';

                // Never guess the side: team identity plus shirt number must agree.
                if ($side === null) continue;

                if ($side === 'home' && $apiTeamId > 0 && !$apiHomeTeamId) {
                    $match->api_home_team_id = $apiTeamId;
                    $apiHomeTeamId = $apiTeamId;
                    $matchChanged = true;
                } elseif ($side === 'away' && $apiTeamId > 0 && !$apiAwayTeamId) {
                    $match->api_away_team_id = $apiTeamId;
                    $apiAwayTeamId = $apiTeamId;
                    $matchChanged = true;
                }

                $apiPlayersByNumber = [];
                $rows = array_merge(
                    $teamLineup['startXI'] ?? [],
                    $teamLineup['substitutes'] ?? []
                );
                foreach ($rows as $row) {
                    $player = $row['player'] ?? [];
                    $number = trim((string) ($player['number'] ?? ''));
                    $name = trim((string) ($player['name'] ?? ''));
                    if ($number !== '' && $name !== '' && !preg_match('/[\x{0600}-\x{06FF}]/u', $name)) {
                        $apiPlayersByNumber[$number] = $name;
                    }
                }

                $competitorKey = $side === 'home' ? 'homeCompetitor' : 'awayCompetitor';
                foreach (data_get($game, $competitorKey . '.lineups.members', []) as $lineupMember) {
                    $memberId = (int) ($lineupMember['id'] ?? 0);
                    $memberIndex = $membersById[$memberId] ?? null;
                    if ($memberIndex === null || !isset($members[$memberIndex])) continue;

                    $identity = $members[$memberIndex];
                    $number = trim((string) ($identity['jerseyNumber'] ?? $lineupMember['jerseyNumber'] ?? ''));
                    if ($number === '' || empty($apiPlayersByNumber[$number])) continue;

                    $members[$memberIndex]['name_en'] = $apiPlayersByNumber[$number];
                    $matchChanged = true;
                }
            }

            if ($matchChanged) {
                $payload['game']['members'] = $members;
                $match->korafor_data = $payload;
                $match->save();
                $updated++;
                $this->info("Saved English player names for MatchGame #{$match->id}.");
            } else {
                $skipped++;
                Log::notice('English player-name enrichment found no safe team/number matches', [
                    'match_id' => $match->id,
                    'api_fixture_id' => $fixtureId,
                ]);
            }
        }

        $this->info("English-name enrichment completed: {$updated} matches updated; {$skipped} skipped.");
        return self::SUCCESS;
    }
}
