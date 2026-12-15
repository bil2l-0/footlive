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
    private function getEventsByDate(string $date): array
    {
        return Cache::remember('sofascore_football_events_' . $date, now()->addMinutes(30), function () use ($date) {
            try {
                $response = Http::timeout(20)
                    ->retry(2, 800)
                    ->withHeaders([
                        'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120 Safari/537.36',
                        'Accept' => 'application/json, text/plain, */*',
                        'Referer' => 'https://www.sofascore.com/',
                    ])
                    ->get($this->baseUrl . '/sport/football/scheduled-events/' . $date);

                if (!$response->successful()) {
                    Log::warning('SofaScore scheduled events request failed', [
                        'date' => $date,
                        'status' => $response->status(),
                    ]);

                    return [];
                }

                $events = $response->json('events');

                return is_array($events) ? $events : [];
            } catch (Throwable $e) {
                Log::warning('SofaScore scheduled events exception', [
                    'date' => $date,
                    'message' => $e->getMessage(),
                ]);

                return [];
            }
        });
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
        Carbon $matchStartsAt
    ): ?array {
        $homeWanted = $this->normalizeTeamName($homeName);
        $awayWanted = $this->normalizeTeamName($awayName);

        if ($homeWanted === '' || $awayWanted === '') {
            return null;
        }

        $events = $this->getEventsByDate($date);
        $matches = [];

        foreach ($events as $event) {
            $home = $this->normalizeTeamName(
                $event['homeTeam']['name'] ?? $event['home_team']['name'] ?? ''
            );
            $away = $this->normalizeTeamName(
                $event['awayTeam']['name'] ?? $event['away_team']['name'] ?? ''
            );

            if ($home !== $homeWanted || $away !== $awayWanted) {
                continue;
            }

            $timestamp = $event['startTimestamp'] ?? $event['start_timestamp'] ?? null;

            if (!$timestamp) {
                continue;
            }

            $eventStart = Carbon::createFromTimestamp((int) $timestamp, 'UTC');
            if ($eventStart->copy()->timezone('Africa/Casablanca')->toDateString() !== $date) {
                continue;
            }

            // حماية إضافية من مباراة أخرى بنفس الفريقين في نفس اليوم.
            if (abs($eventStart->timestamp - $matchStartsAt->timestamp) > 6 * 60 * 60) {
                continue;
            }

            $tournament = $event['tournament'] ?? [];
            $uniqueTournament = $tournament['uniqueTournament'] ?? [];
            $competitionName = $uniqueTournament['name']
                ?? $tournament['name']
                ?? $tournament['unique_tournament_name']
                ?? null;

            if (!$competitionName) {
                continue;
            }

            $tournamentId = $uniqueTournament['id']
                ?? $tournament['uniqueTournamentId']
                ?? $tournament['unique_tournament_id']
                ?? null;

            $category = $tournament['category'] ?? [];
            $categoryName = is_array($category)
                ? ($category['name'] ?? '')
                : (string) $category;

            // البطولات المحلية: نترك الشعار فارغاً ليستعمل الموقع علم البلد.
            // البطولات القارية والدولية: نستعمل شعار البطولة من SofaScore.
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

        // لا نخمن إذا كانت النتيجة غير موجودة أو غير فريدة.
        if (count($matches) !== 1) {
            return null;
        }

        return $matches[0];
    }
}
