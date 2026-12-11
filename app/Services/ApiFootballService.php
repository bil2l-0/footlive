<?php

namespace App\Services;
use Illuminate\Support\Str;
use App\Models\MatchGame;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Carbon;
use Throwable;

class ApiFootballService
{
    private string $baseUrl = 'https://v3.football.api-sports.io';

    private int $dailyLimit = 100;

    /**
     * عدد الطلبات المستعملة اليوم.
     */
    public function usedRequests(): int
    {
        return (int) Cache::get($this->quotaKey(), 0);
    }

    /**
     * عدد الطلبات المتبقية.
     */
    public function remainingRequests(): int
    {
        return max(0, $this->dailyLimit - $this->usedRequests());
    }

    private function quotaKey(): string
    {
        return 'api_football_requests_' . now('UTC')->toDateString();
    }

    /**
     * إرسال طلب واحد مع احتساب الاستهلاك.
     */
    private function requestEndpoint(
        string $endpoint,
        array $params = []
    ): ?array {
        $apiKey = config('services.api_football.key');

        if (!$apiKey || $this->remainingRequests() <= 0) {
            Log::warning('API-Football quota exhausted or API key missing.');
            return null;
        }

        try {
            Cache::add(
                $this->quotaKey(),
                0,
                now('UTC')->endOfDay()
            );

            $count = Cache::increment($this->quotaKey());

            if ($count > $this->dailyLimit) {
                Cache::decrement($this->quotaKey());

                Log::warning('API-Football daily limit reached.');

                return null;
            }

            $response = Http::withHeaders([
                'x-apisports-key' => $apiKey,
            ])
                ->timeout(20)
                ->get($this->baseUrl . '/' . $endpoint, $params);

            if (!$response->successful()) {
                Log::warning('API-Football HTTP error', [
                    'endpoint' => $endpoint,
                    'status' => $response->status(),
                ]);

                return null;
            }

            $json = $response->json();

            if (!empty($json['errors'])) {
                Log::warning('API-Football API error', [
                    'endpoint' => $endpoint,
                    'errors' => $json['errors'],
                ]);

                return null;
            }

            return $json['response'] ?? [];

        } catch (Throwable $e) {
            Log::error('API-Football request exception', [
                'endpoint' => $endpoint,
                'message' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * جلب الإحصائيات والتشكيلة والأحداث.
     */
    public function getFixtureData(int $fixtureId): array
    {
        if ($fixtureId <= 0) {
            return [
                'statistics' => [],
                'lineups' => [],
                'events' => [],
            ];
        }

        return [
            'statistics' => $this->getEndpointData(
                'statistics',
                $fixtureId,
                60
            ),

            'lineups' => $this->getEndpointData(
                'lineups',
                $fixtureId,
                720
            ),

            'events' => $this->getEndpointData(
                'events',
                $fixtureId,
                60
            ),
        ];
    }

    /**
     * جلب البيانات مع احترام Cache.
     */
    private function getEndpointData(
        string $endpoint,
        int $fixtureId,
        int $cacheMinutes
    ): array {
        $key = "api_football_{$endpoint}_{$fixtureId}";

        return Cache::remember(
            $key,
            now()->addMinutes($cacheMinutes),
            function () use ($endpoint, $fixtureId) {
                return $this->requestEndpoint(
                    'fixtures/' . $endpoint,
                    ['fixture' => $fixtureId]
                ) ?? [];
            }
        );
    }

    /**
     * تحديث الإحصائيات والأحداث للمباراة المباشرة.
     */
    public function refreshFixtureData(
        int $fixtureId,
        bool $includeLineups = false
    ): array {
        if ($fixtureId <= 0) {
            return [];
        }

        $result = [];

        foreach (['statistics', 'events'] as $endpoint) {
            if ($this->remainingRequests() <= 0) {
                break;
            }

            $data = $this->requestEndpoint(
                'fixtures/' . $endpoint,
                ['fixture' => $fixtureId]
            );

            if ($data !== null) {
                Cache::put(
                    "api_football_{$endpoint}_{$fixtureId}",
                    $data,
                    now()->addHour()
                );

                $result[$endpoint] = $data;
            }
        }

        // التشكيلة كتجلب مرة واحدة فقط إذا ما كانتش مخزنة.
        $lineupKey = "api_football_lineups_{$fixtureId}";

        if (
            $includeLineups &&
            !Cache::has($lineupKey) &&
            $this->remainingRequests() > 0
        ) {
            $lineups = $this->requestEndpoint(
                'fixtures/lineups',
                ['fixture' => $fixtureId]
            );

            if ($lineups !== null) {
                Cache::put(
                    $lineupKey,
                    $lineups,
                    now()->addDays(30)
                );

                $result['lineups'] = $lineups;
            }
        }

        return $result;
    }

    /**
     * جلب مباريات تاريخ معين.
     * الطلب كيتخزن 12 ساعة باش ما يتعاودش.
     */
    /**
 * جلب مباريات اليوم مع تحديث Cache كل ساعة.
 */

public function getFixturesByDate(string $date): array
{
    $key = 'api_football_fixtures_' . $date;

    $cached = Cache::get($key);

    if (is_array($cached)) {
        return $cached;
    }

    $fixtures = $this->requestEndpoint('fixtures', [
        'date' => $date,
        'timezone' => 'Africa/Casablanca',
    ]);

    if ($fixtures !== null) {
        Cache::put(
            $key,
            $fixtures,
            now()->addHours(12)
        );

        return $fixtures;
    }

    return [];
}

public function getFreshFixturesByDate(string $date): array
{
    $key = 'api_football_fresh_fixtures_' . $date;

    return Cache::remember(
        $key,
        now()->addHour(),
        function () use ($date) {
            return $this->requestEndpoint('fixtures', [
                'date' => $date,
                'timezone' => 'Africa/Casablanca',
            ]) ?? [];
        }
    );
}

    /**
     * توحيد أسماء الفرق.
     */
    
private function normalizeTeamName(string $name): string
{
    // Convert accented characters to ASCII.
    $name = Str::ascii($name);

    // Lowercase and remove common club prefixes and suffixes.
    $name = strtolower(trim($name));

    $name = preg_replace(
        '/\b(football club|soccer club|fc|cf|sc|afc|cfc|sfc)\b/i',
        ' ',
        $name
    );

    // Remove all spaces and punctuation.
    $name = preg_replace('/[^a-z0-9]/', '', $name) ?? '';

    $aliases = [
        'realmadrid' => 'realmadrid',
        'barcelona' => 'barcelona',
        'manchestercity' => 'manchestercity',
        'juventus' => 'juventus',
        'petrojet' => 'petrojet',
        'pyramids' => 'pyramids',
        'alahly' => 'alahly',
        'acmilan' => 'acmilan',
    ];

    return $aliases[$name] ?? $name;
}


    /**
     * البحث عن Fixture ID بتطابق الفريقين والتاريخ.
     */
    public function findFixtureIdForTeamsOnDate(
        string $date,
        string $homeName,
        string $awayName,
        ?string $competitionName = null
    ): ?int {
        $fixtures = $this->getFixturesByDate($date);

        $homeName = $this->normalizeTeamName($homeName);
        $awayName = $this->normalizeTeamName($awayName);

        $candidates = [];

        foreach ($fixtures as $fixture) {
            $apiHome = $this->normalizeTeamName(
                $fixture['teams']['home']['name'] ?? ''
            );

            $apiAway = $this->normalizeTeamName(
                $fixture['teams']['away']['name'] ?? ''
            );

            if (
                $apiHome === $homeName &&
                $apiAway === $awayName
            ) {
                $candidates[] = $fixture;
            }
        }

        if (count($candidates) === 1) {
            return (int) $candidates[0]['fixture']['id'];
        }

        if (count($candidates) > 1 && $competitionName) {
            $wantedCompetition = strtolower(
                preg_replace('/[^a-z0-9]/i', '', $competitionName)
            );

            $matched = [];

            foreach ($candidates as $candidate) {
                $apiCompetition = strtolower(
                    preg_replace(
                        '/[^a-z0-9]/i',
                        '',
                        $candidate['league']['name'] ?? ''
                    )
                );

                if ($apiCompetition === $wantedCompetition) {
                    $matched[] = $candidate;
                }
            }

            if (count($matched) === 1) {
                return (int) $matched[0]['fixture']['id'];
            }
        }

        return null;
    }
}
