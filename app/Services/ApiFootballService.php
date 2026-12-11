<?php

namespace App\Services;

use Illuminate\Support\Str;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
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

    /**
     * مفتاح احتساب الطلبات حسب تاريخ UTC.
     */
    private function quotaKey(): string
    {
        return 'api_football_requests_' . now('UTC')->toDateString();
    }

    /**
     * إرسال طلب واحد مع احترام الحد اليومي.
     */
    private function requestEndpoint(
        string $endpoint,
        array $params = []
    ): ?array {
        $apiKey = config('services.api_football.key');

        if (!$apiKey) {
            Log::warning('API-Football API key is missing.');
            return null;
        }

        if ($this->remainingRequests() <= 0) {
            Log::warning('API-Football daily quota exhausted.');
            return null;
        }

        try {
            $key = $this->quotaKey();

            Cache::add(
                $key,
                0,
                now('UTC')->endOfDay()
            );

            $count = Cache::increment($key);

            if ($count > $this->dailyLimit) {
                Cache::decrement($key);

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
     * جلب البيانات مع Cache.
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
     * تحديث إحصائيات وأحداث المباراة المباشرة.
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

        // جلب التشكيلة مرة واحدة فقط.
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
     * Cache لمدة ساعة.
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
                now()->addHour()
            );

            return $fixtures;
        }

        return [];
    }

    /**
     * جلب نتائج اليوم أو الأمس بتحديث دوري.
     */
    public function getFreshFixturesByDate(string $date): array
    {
        $key = 'api_football_fresh_fixtures_' . $date;

        $today = now('Africa/Casablanca')->toDateString();

        $cacheMinutes = $date === $today ? 30 : 60;

        return Cache::remember(
            $key,
            now()->addMinutes($cacheMinutes),
            function () use ($date) {
                return $this->requestEndpoint('fixtures', [
                    'date' => $date,
                    'timezone' => 'Africa/Casablanca',
                ]) ?? [];
            }
        );
    }

    /**
     * توحيد أسماء الفرق ومطابقة الاختلافات المعروفة.
     */
    private function normalizeTeamName(string $name): string
    {
        $name = Str::ascii($name);
        $name = strtolower(trim($name));

        // إزالة الكلمات الشائعة في أسماء الأندية.
        $name = preg_replace(
            '/\b(football club|soccer club|fc|cf|sc|afc|cfc|sfc)\b/i',
            ' ',
            $name
        ) ?? '';

        // حذف المسافات والرموز.
        $name = preg_replace('/[^a-z0-9]/', '', $name) ?? '';

        // أسماء بديلة معروفة.
        $aliases = [

            // England
            'mancity' => 'manchestercity',
            'manchestercity' => 'manchestercity',

            'manutd' => 'manchesterunited',
            'manunited' => 'manchesterunited',
            'manchesterunited' => 'manchesterunited',

            'spurs' => 'tottenhamhotspur',
            'tottenham' => 'tottenhamhotspur',
            'tottenhamhotspur' => 'tottenhamhotspur',

            'wolves' => 'wolverhamptonwanderers',
            'wolverhampton' => 'wolverhamptonwanderers',
            'wolverhamptonwanderers' => 'wolverhamptonwanderers',

            'newcastle' => 'newcastleunited',
            'newcastleunited' => 'newcastleunited',

            'westham' => 'westhamunited',
            'westhamunited' => 'westhamunited',

            // Spain
            'atletico' => 'atleticomadrid',
            'atleticodemadrid' => 'atleticomadrid',
            'atleticomadrid' => 'atleticomadrid',

            'realmadrid' => 'realmadrid',
            'barcelona' => 'barcelona',

            'athleticbilbao' => 'athleticclub',
            'athleticclub' => 'athleticclub',

            // France
            'psg' => 'parissaintgermain',
            'paris' => 'parissaintgermain',
            'parissaintgermain' => 'parissaintgermain',

            // Germany
            'bayernmunchen' => 'bayernmunich',
            'bayernmunich' => 'bayernmunich',

            'dortmund' => 'borussiadortmund',
            'borussiadortmund' => 'borussiadortmund',

            // Italy
            'inter' => 'inter',
            'internazionale' => 'inter',
            'intermilan' => 'inter',

            'acmilan' => 'acmilan',
            'milan' => 'acmilan',

            'juventus' => 'juventus',

            // Egypt
            'alahly' => 'alahly',
            'alahlly' => 'alahly',
            'pyramids' => 'pyramids',
            'petrojet' => 'petrojet',

        ];

        return $aliases[$name] ?? $name;
    }

    /**
     * توحيد اسم البطولة.
     */
    private function normalizeCompetitionName(string $name): string
    {
        $name = Str::ascii($name);
        $name = strtolower(trim($name));

        return preg_replace('/[^a-z0-9]/', '', $name) ?? '';
    }

    /**
     * البحث عن Fixture ID بالتاريخ والفريقين.
     * لا يرجع ID إلا عند وجود تطابق مؤكد.
     */
    public function findFixtureIdForTeamsOnDate(
        string $date,
        string $homeName,
        string $awayName,
        ?string $competitionName = null
    ): ?int {
        $fixtures = $this->getFixturesByDate($date);

        if (empty($fixtures)) {
            return null;
        }

        $homeName = $this->normalizeTeamName($homeName);
        $awayName = $this->normalizeTeamName($awayName);

        if ($homeName === '' || $awayName === '') {
            return null;
        }

        $candidates = [];

        foreach ($fixtures as $fixture) {
            $apiHome = $this->normalizeTeamName(
                $fixture['teams']['home']['name'] ?? ''
            );

            $apiAway = $this->normalizeTeamName(
                $fixture['teams']['away']['name'] ?? ''
            );

            // خاص الفريق المستضيف والضيف يتطابقو بنفس الترتيب.
            if (
                $apiHome === $homeName &&
                $apiAway === $awayName
            ) {
                $candidates[] = $fixture;
            }
        }

        // تطابق وحيد: نقدر نربط المباراة.
        if (count($candidates) === 1) {
            $fixtureId = $candidates[0]['fixture']['id'] ?? null;

            return $fixtureId ? (int) $fixtureId : null;
        }

        // أكثر من مباراة بنفس الفريقين: نتحقق من البطولة.
        if (count($candidates) > 1 && $competitionName) {
            $wantedCompetition = $this->normalizeCompetitionName(
                $competitionName
            );

            $matched = [];

            foreach ($candidates as $candidate) {
                $apiCompetition = $this->normalizeCompetitionName(
                    $candidate['league']['name'] ?? ''
                );

                if (
                    $wantedCompetition !== '' &&
                    $apiCompetition === $wantedCompetition
                ) {
                    $matched[] = $candidate;
                }
            }

            if (count($matched) === 1) {
                $fixtureId = $matched[0]['fixture']['id'] ?? null;

                return $fixtureId ? (int) $fixtureId : null;
            }
        }

        // ما كاينش تطابق مؤكد، ما نربطوش المباراة.
        return null;
    }
}
