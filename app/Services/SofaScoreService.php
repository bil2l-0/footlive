<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Throwable;

class SofaScoreService
{
    private string $baseUrl = 'https://api.sofascore.com/api/v1';

    /**
     * جلب مباريات يوم كامل من SofaScore.
     * يتم تخزين النتيجة 30 دقيقة لتفادي تكرار الطلب لكل مباراة.
     */
    private function getEventsByDate(string $date, ?array &$requestDiagnostics = null): array
    {
        // استعمل مفتاحاً جديداً حتى لا نقرأ نتائج الكاش القديمة التي لا تحتوي على التشخيص.
        $cached = Cache::remember('sofascore_football_events_v2_' . $date, now()->addMinutes(30), function () use ($date) {
            try {
                $response = Http::timeout(20)
                    ->retry(2, 800)
                    ->withHeaders([
                        'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120 Safari/537.36',
                        'Accept' => 'application/json, text/plain, */*',
                        'Referer' => 'https://www.sofascore.com/',
                    ])
                    ->get($this->baseUrl . '/sport/football/scheduled-events/' . $date);

                $body = $response->body();
                $events = $response->successful() ? $response->json('events') : null;
                $events = is_array($events) ? $events : [];

                $details = [
                    'http_status' => $response->status(),
                    'successful' => $response->successful(),
                    'content_type' => $response->header('Content-Type'),
                    'response_excerpt' => mb_substr(trim($body), 0, 300),
                    'events_count' => count($events),
                    'error' => $response->successful() && !is_array($response->json('events'))
                        ? 'JSON response has no events array'
                        : null,
                ];

                if (!$response->successful()) {
                    Log::warning('SofaScore scheduled events request failed', [
                        'date' => $date,
                        ...$details,
                    ]);
                }

                return ['events' => $events, 'diagnostics' => $details];
            } catch (Throwable $e) {
                $details = [
                    'http_status' => null,
                    'successful' => false,
                    'content_type' => null,
                    'response_excerpt' => null,
                    'events_count' => 0,
                    'error' => get_class($e) . ': ' . $e->getMessage(),
                ];

                Log::warning('SofaScore scheduled events exception', [
                    'date' => $date,
                    ...$details,
                ]);

                return ['events' => [], 'diagnostics' => $details];
            }
        });

        $requestDiagnostics = $cached['diagnostics'] ?? [
            'http_status' => null,
            'successful' => false,
            'content_type' => null,
            'response_excerpt' => null,
            'events_count' => 0,
            'error' => 'Unexpected cached response format',
        ];

        return $cached['events'] ?? [];
    }

    private function normalizeTeamName(string $name): string
    {
        $name = Str::ascii(Str::lower(trim($name)));
        $name = preg_replace('/\b(fc|cf|sc|afc|cfc|sfc|football club)\b/i', ' ', $name) ?? '';
        $name = preg_replace('/[^a-z0-9]/', '', $name) ?? '';

        $aliases = [
            'mancity' => 'manchestercity',
            'manutd' => 'manchesterunited',
            'manunited' => 'manchesterunited',
            'psg' => 'parissaintgermain',
            'paris' => 'parissaintgermain',
            'atletico' => 'atleticomadrid',
            'atleticodemadrid' => 'atleticomadrid',
            'intermilan' => 'inter',
            'internazionale' => 'inter',
            'milan' => 'acmilan',
            'bayernmunchen' => 'bayernmunich',
            'dortmund' => 'borussiadortmund',
            'spurs' => 'tottenhamhotspur',
            'tottenham' => 'tottenhamhotspur',
        ];

        return $aliases[$name] ?? $name;
    }

    /**
     * لا نرجع البطولة إلا إذا تطابق الفريقان بالترتيب والتاريخ والوقت.
     */
    public function findCompetitionForTeamsOnDate(
        string $date,
        string $homeName,
        string $awayName,
        Carbon $matchStartsAt,
        ?array &$diagnostics = null
    ): ?array {
        $homeWanted = $this->normalizeTeamName($homeName);
        $awayWanted = $this->normalizeTeamName($awayName);

        $diagnostics = [
            'date' => $date,
            'requested_home' => $homeName,
            'requested_away' => $awayName,
            'normalized_home' => $homeWanted,
            'normalized_away' => $awayWanted,
            'events_count' => 0,
            'team_pair_matches' => 0,
            'time_matches' => 0,
            'competition_matches' => 0,
            'candidate_teams' => [],
            'reason' => null,
        ];

        if ($homeWanted === '' || $awayWanted === '') {
            $diagnostics['reason'] = 'empty_normalized_team_name';
            return null;
        }

        $requestDiagnostics = [];
        $events = $this->getEventsByDate($date, $requestDiagnostics);
        $diagnostics['request'] = $requestDiagnostics;
        $diagnostics['events_count'] = count($events);
        $matches = [];

        foreach ($events as $event) {
            $rawHome = $event['homeTeam']['name'] ?? $event['home_team']['name'] ?? '';
            $rawAway = $event['awayTeam']['name'] ?? $event['away_team']['name'] ?? '';

            if (count($diagnostics['candidate_teams']) < 8) {
                $diagnostics['candidate_teams'][] = [
                    'home' => $rawHome,
                    'away' => $rawAway,
                ];
            }

            $home = $this->normalizeTeamName((string) $rawHome);
            $away = $this->normalizeTeamName((string) $rawAway);

            if ($home !== $homeWanted || $away !== $awayWanted) {
                continue;
            }

            $diagnostics['team_pair_matches']++;
            $timestamp = $event['startTimestamp'] ?? $event['start_timestamp'] ?? null;

            if (!$timestamp) {
                continue;
            }

            $eventStart = Carbon::createFromTimestamp((int) $timestamp, 'UTC');
            if ($eventStart->copy()->timezone('Africa/Casablanca')->toDateString() !== $date) {
                continue;
            }

            if (abs($eventStart->timestamp - $matchStartsAt->timestamp) > 6 * 60 * 60) {
                continue;
            }

            $diagnostics['time_matches']++;
            $tournament = $event['tournament'] ?? [];
            $uniqueTournament = $tournament['uniqueTournament'] ?? [];
            $competitionName = $uniqueTournament['name']
                ?? $tournament['name']
                ?? $tournament['unique_tournament_name']
                ?? null;

            if (!$competitionName) {
                continue;
            }

            $diagnostics['competition_matches']++;
            $tournamentId = $uniqueTournament['id']
                ?? $tournament['uniqueTournamentId']
                ?? $tournament['unique_tournament_id']
                ?? null;

            $category = $tournament['category'] ?? [];
            $categoryName = is_array($category)
                ? ($category['name'] ?? '')
                : (string) $category;

            $isInternational = in_array(
                Str::lower($categoryName),
                ['world', 'europe', 'africa', 'asia', 'international'],
                true
            );

            $matches[] = [
                'competition_name' => $competitionName,
                'competition_logo' => ($isInternational && $tournamentId)
                    ? $this->baseUrl . '/unique-tournament/' . (int) $tournamentId . '/image'
                    : null,
            ];
        }

        if (count($matches) !== 1) {
            $diagnostics['reason'] = count($matches) > 1
                ? 'multiple_matching_events'
                : ($diagnostics['events_count'] === 0
                    ? 'no_events_returned'
                    : ($diagnostics['team_pair_matches'] === 0
                        ? 'team_names_not_matched'
                        : ($diagnostics['time_matches'] === 0
                            ? 'kickoff_date_or_time_not_matched'
                            : 'competition_name_missing')));
            return null;
        }

        $diagnostics['reason'] = 'matched';
        return $matches[0];
    }
}
