<?php

namespace App\Services;


use Illuminate\Support\Str;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class ApiFootballService
{
    private string $baseUrl = 'https://v3.football.api-sports.io';

    private int $dailyLimit = 100;

    /**
     * المفاتيح المتوفرة بدون الفارغ أو المكرر.
     */
    private function configuredKeys(): array
    {
        if (!config('services.api_football.enabled', false)) {
            return [];
        }

        $primary = trim((string) config('services.api_football.key', ''));
        $secondary = trim((string) config('services.api_football.secondary_key', ''));

        $keys = [];
        if ($primary !== '') $keys['primary'] = $primary;
        if ($secondary !== '' && $secondary !== $primary) $keys['secondary'] = $secondary;

        return $keys;
    }

    /**
     * تاريخ احتساب الطلبات حسب UTC.
     */
    private function quotaDate(): string
    {
        return now('UTC')->toDateString();
    }

    /**
     * عدد الطلبات المستعملة اليوم.
     */
    public function usedRequests(): int
    {
        $accounts = array_keys($this->configuredKeys());

        if (empty($accounts)) {
            return 0;
        }

        return (int) DB::table('api_football_daily_quotas')
            ->whereIn('account', $accounts)
            ->where('quota_date', $this->quotaDate())
            ->sum('used_requests');
    }

    /**
     * عدد الطلبات المتبقية.
     */
    public function remainingRequests(): int
    {
        $keysCount = count($this->configuredKeys());

        return max(
            0,
            ($keysCount * $this->dailyLimit) - $this->usedRequests()
        );
    }

    /**
     * حجز طلب واحد بشكل آمن باستعمال MySQL.
     * كل حساب عنده 100 طلب يومياً.
     */
    private function reserveApiKey(string $endpoint): ?array
    {
        $keys = $this->configuredKeys();

        if (empty($keys)) {
            return null;
        }

        $accounts = array_keys($keys);
        $date = $this->quotaDate();

        $rotationKey = 'api_football_rotation_' . $date;

        Cache::add($rotationKey, 0, now('UTC')->endOfDay());

        $rotation = Cache::increment($rotationKey) - 1;

        $count = count($accounts);

        for ($i = 0; $i < $count; $i++) {
            $index = ($rotation + $i) % $count;
            $account = $accounts[$index];

            try {
                $reserved = DB::transaction(function () use (
                    $account,
                    $date,
                    $keys,
                    $endpoint
                ) {
                    DB::table('api_football_daily_quotas')->insertOrIgnore([
                        'account' => $account,
                        'quota_date' => $date,
                        'used_requests' => 0,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    $quota = DB::table('api_football_daily_quotas')
                        ->where('account', $account)
                        ->where('quota_date', $date)
                        ->lockForUpdate()
                        ->first();

                    if (!$quota || $quota->used_requests >= $this->dailyLimit) {
                        return false;
                    }

                    // Keep 25% of each key available for match-detail fallback.
                    // Fixture discovery/import can use up to 75%, so IDs can be linked
                    // for today's matches before the details queue is processed.
                    $detailEndpoints = [
                        'fixtures/statistics',
                        'fixtures/events',
                        'fixtures/lineups',
                    ];
                    $isMatchDetailRequest = in_array($endpoint, $detailEndpoints, true);
                    $fixtureRequestLimit = (int) floor($this->dailyLimit * 0.75);

                    if (
                        !$isMatchDetailRequest &&
                        $quota->used_requests >= $fixtureRequestLimit
                    ) {
                        return false;
                    }

                    DB::table('api_football_daily_quotas')
                        ->where('id', $quota->id)
                        ->update([
                            'used_requests' => $quota->used_requests + 1,
                            'updated_at' => now(),
                        ]);

                    return [
                        'key' => $keys[$account],
                        'account' => $account,
                    ];
                }, 5);

                if ($reserved !== false) {
                    return $reserved;
                }
            } catch (Throwable $e) {
                Log::error('API-Football quota reservation failed', [
                    'account' => $account,
                    'message' => $e->getMessage(),
                ]);

                return null;
            }
        }

        return null;
    }

    /**
     * إرسال طلب واحد مع احترام الحد اليومي.
     */
    private function requestEndpoint(
        string $endpoint,
        array $params = []
    ): ?array {
        $reserved = $this->reserveApiKey($endpoint);

        if (!$reserved) {
            Log::warning('API-Football quota exhausted or API keys missing.');

            return null;
        }

        try {
            $response = Http::withHeaders([
                'x-apisports-key' => $reserved['key'],
            ])
                ->timeout(20)
                ->get($this->baseUrl . '/' . $endpoint, $params);

            if (!$response->successful()) {
                Log::warning('API-Football HTTP error', [
                    'endpoint' => $endpoint,
                    'status' => $response->status(),
                    'account' => $reserved['account'],
                ]);

                return null;
            }

            $json = $response->json();

            if (!is_array($json)) {
                Log::warning('API-Football invalid JSON response', [
                    'endpoint' => $endpoint,
                    'account' => $reserved['account'],
                ]);

                return null;
            }

            if (!empty($json['errors'])) {
                Log::warning('API-Football API error', [
                    'endpoint' => $endpoint,
                    'errors' => $json['errors'],
                    'account' => $reserved['account'],
                ]);

                return null;
            }

            // Synchronize our local quota with the provider's authoritative usage.
            $providerUsed = data_get($json, 'requests.current');
            if (is_numeric($providerUsed)) {
                DB::table('api_football_daily_quotas')->updateOrInsert(
                    [
                        'account' => $reserved['account'],
                        'quota_date' => $this->quotaDate(),
                    ],
                    [
                        'used_requests' => min($this->dailyLimit, max(0, (int) $providerUsed)),
                        'updated_at' => now(),
                        'created_at' => now(),
                    ]
                );
            }

            return $json['response'] ?? [];

        } catch (Throwable $e) {
            Log::error('API-Football request exception', [
                'endpoint' => $endpoint,
                'account' => $reserved['account'],
                'message' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * قراءة بيانات المباراة من Cache فقط، دون استهلاك API Requests عند فتح الصفحة.
     */
    public function getCachedFixtureData(int $fixtureId): array
    {
        if ($fixtureId <= 0) {
            return ['statistics' => [], 'lineups' => [], 'events' => []];
        }

        return [
            'statistics' => Cache::get("api_football_statistics_{$fixtureId}", []),
            'lineups' => Cache::get("api_football_lineups_{$fixtureId}", []),
            'events' => Cache::get("api_football_events_{$fixtureId}", []),
        ];
    }

    /**
     * تحديث إحصائيات مباراة واحدة فقط بطلب API واحد.
     * نحتافظو بآخر إحصائيات لمدة 3 ساعات حتى لا تختفي بين التحديثات المتباعدة.
     */
    public function refreshStatistics(int $fixtureId): ?array
    {
        if ($fixtureId <= 0) {
            return null;
        }

        $data = $this->requestEndpoint('fixtures/statistics', [
            'fixture' => $fixtureId,
        ]);

        if ($data !== null) {
            // Empty statistics usually mean the provider has not published them yet.
            // Retry soon instead of freezing an empty response for three hours.
            Cache::put(
                "api_football_statistics_{$fixtureId}",
                $data,
                !empty($data) ? now()->addHours(3) : now()->addMinutes(15)
            );
        }

        return $data;
    }

    /**
     * Refresh match events from API-Football and keep the latest response cached.
     */
    public function refreshEvents(int $fixtureId, int $cacheMinutes = 15): ?array
    {
        if ($fixtureId <= 0) {
            return null;
        }

        $data = $this->requestEndpoint('fixtures/events', [
            'fixture' => $fixtureId,
        ]);

        if ($data !== null) {
            Cache::put(
                "api_football_events_{$fixtureId}",
                $data,
                now()->addMinutes(max(1, $cacheMinutes))
            );
        }

        return $data;
    }

    /**
     * Resolve and cache the API-Football home/away team IDs for a linked fixture.
     */
    /**
     * Return the complete home/away team payload (IDs, names and official crests)
     * for a fixture. Cached for 30 days to avoid repeated quota usage.
     */
    public function getFixtureTeams(int $fixtureId): array
    {
        if ($fixtureId <= 0) return [];

        $key = "api_football_fixture_teams_{$fixtureId}";
        if (Cache::has($key)) return Cache::get($key) ?? [];

        $fixtures = $this->requestEndpoint('fixtures', ['id' => $fixtureId]);
        $teams = is_array($fixtures) ? ($fixtures[0]['teams'] ?? []) : [];
        if (!empty($teams)) Cache::put($key, $teams, now()->addDays(30));

        return is_array($teams) ? $teams : [];
    }

    public function getFixtureTeamIds(int $fixtureId): array
    {
        return $this->getFixtureTeams($fixtureId);
    }

    /**
     * Refresh lineups. Empty responses are retried after 15 minutes;
     * published lineups are cached for 30 days.
     */
    public function refreshLineups(int $fixtureId): ?array
    {
        if ($fixtureId <= 0) {
            return null;
        }

        $key = "api_football_lineups_{$fixtureId}";

        if (Cache::has($key)) {
            return Cache::get($key) ?? [];
        }

        $data = $this->requestEndpoint('fixtures/lineups', [
            'fixture' => $fixtureId,
        ]);

        if ($data !== null) {
            Cache::put(
                $key,
                $data,
                empty($data) ? now()->addMinutes(15) : now()->addDays(30)
            );
        }

        return $data;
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
            'statistics' => $this->getEndpointData('statistics', $fixtureId, 15),
            'lineups' => $this->getEndpointData('lineups', $fixtureId, 720),
            'events' => $this->getEndpointData('events', $fixtureId, 15),
        ];
    }

    /**
     * جلب البيانات مع Cache.
     * لا نخزن نتيجة الفشل.
     */
    private function getEndpointData(
        string $endpoint,
        int $fixtureId,
        int $cacheMinutes
    ): array {
        $key = "api_football_{$endpoint}_{$fixtureId}";

        if (Cache::has($key)) {
            return Cache::get($key) ?? [];
        }

        $data = $this->requestEndpoint(
            'fixtures/' . $endpoint,
            ['fixture' => $fixtureId]
        );

        if ($data !== null) {
            Cache::put($key, $data, now()->addMinutes($cacheMinutes));

            return $data;
        }

        return [];
    }

    /**
     * تحديث الإحصائيات والأحداث والتشكيلات.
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
            $cacheKey = "api_football_{$endpoint}_{$fixtureId}";

            if (Cache::has($cacheKey)) {
                $result[$endpoint] = Cache::get($cacheKey) ?? [];
                continue;
            }

            if ($this->remainingRequests() <= 0) {
                continue;
            }

            $data = $this->requestEndpoint(
                'fixtures/' . $endpoint,
                ['fixture' => $fixtureId]
            );

            if ($data !== null) {
                Cache::put($cacheKey, $data, now()->addMinutes(15));

                $result[$endpoint] = $data;
            }
        }

        // التشكيلة: تخزين لمدة 30 يوماً.
        $lineupKey = "api_football_lineups_{$fixtureId}";

        if (Cache::has($lineupKey)) {
            if ($includeLineups) {
                $result['lineups'] = Cache::get($lineupKey) ?? [];
            }
        } elseif (
            $includeLineups &&
            $this->remainingRequests() > 0
        ) {
            $lineups = $this->requestEndpoint(
                'fixtures/lineups',
                ['fixture' => $fixtureId]
            );

            if ($lineups !== null) {
                Cache::put($lineupKey, $lineups, now()->addDays(30));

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
        // نفس Cache ديال مزامنة النتائج، لتفادي طلب API مكرر
        // لنفس التاريخ عند ربط المباريات وجلب بيانات البطولات.
        return $this->getFreshFixturesByDate($date);
    }

    /**
     * جلب نتائج اليوم أو الأمس بتحديث دوري.
     * لا نخزن فشل API داخل Cache.
     */
    public function getFreshFixturesByDate(string $date): array
    {
        $key = 'api_football_fresh_fixtures_' . $date;

        if (Cache::has($key)) {
            return Cache::get($key) ?? [];
        }

        $today = now('Africa/Casablanca')->toDateString();

        $cacheMinutes = $date === $today ? 30 : 60;

        $fixtures = $this->requestEndpoint('fixtures', [
            'date' => $date,
            'timezone' => 'Africa/Casablanca',
        ]);

        if ($fixtures !== null) {
            Cache::put($key, $fixtures, now()->addMinutes($cacheMinutes));

            return $fixtures;
        }

        return [];
    }

    /**
     * Fetch every available page in the three-day window. API-Football
     * paginates fixtures (normally 20 per page); reading only page 1 silently
     * misses most domestic cups and continental/international matches.
     */
    private function getFixturesAroundDate(string $date): array
    {
        try {
            $center = new \DateTimeImmutable($date);
        } catch (\Throwable $e) {
            return [];
        }

        $from = $center->modify('-1 day')->format('Y-m-d');
        $to = $center->modify('+1 day')->format('Y-m-d');
        $key = "api_football_fixtures_window_v3_{$from}_{$to}";

        if (Cache::has($key)) {
            return Cache::get($key) ?? [];
        }

        // API-Football's date filter is more reliable than a from/to range
        // for this lookup. Fetch each of the three calendar dates separately
        // and paginate each date so cup/continental fixtures are not missed.
        $allFixtures = [];
        $maxPagesPerDate = 10;

        for ($day = $center->modify('-1 day'); $day <= $center->modify('+1 day'); $day = $day->modify('+1 day')) {
            $dayString = $day->format('Y-m-d');
            $dayFixtures = [];

            for ($page = 1; $page <= $maxPagesPerDate; $page++) {
                if ($this->remainingRequests() <= 0) {
                    Log::warning('API-Football fixture discovery stopped: no requests remaining', [
                        'date' => $dayString,
                        'page' => $page,
                    ]);
                    break;
                }

                $response = $this->requestEndpoint('fixtures', [
                    'date' => $dayString,
                    'timezone' => 'Africa/Casablanca',
                    'page' => $page,
                ]);

                if ($response === null || empty($response)) {
                    break;
                }

                $dayFixtures = array_merge($dayFixtures, $response);
                if (count($response) < 20) {
                    break;
                }
            }

            $allFixtures = array_merge($allFixtures, $dayFixtures);
            Log::info('API-Football fixture date loaded', [
                'date' => $dayString,
                'fixtures_loaded' => count($dayFixtures),
            ]);
        }

        // De-duplicate fixtures in case the provider returns overlapping pages.
        $unique = [];
        foreach ($allFixtures as $fixture) {
            $fixtureId = (int) data_get($fixture, 'fixture.id', 0);
            if ($fixtureId > 0) $unique[$fixtureId] = $fixture;
        }
        $allFixtures = array_values($unique);

        if (!empty($allFixtures)) {
            Cache::put($key, $allFixtures, now()->addHours(12));
        }

        Log::info('API-Football fixture window loaded', [
            'from' => $from,
            'to' => $to,
            'fixtures_loaded' => count($allFixtures),
            'pages_per_date_limit' => $maxPagesPerDate,
            'possibly_truncated' => count($allFixtures) >= (3 * $maxPagesPerDate * 20),
        ]);

        return $allFixtures;
    }

    /**
     * توحيد أسماء الفرق ومطابقة الاختلافات المعروفة.
     */
    private function normalizeTeamName(string $name): string
    {
        $name = Str::ascii($name);
        $name = strtolower(trim($name));
        $name = preg_replace(
            '/\b(football club|soccer club|fc|cf|sc|afc|cfc|sfc)\b/i',
            ' ',
            $name
        ) ?? '';
        $name = preg_replace('/[^a-z0-9]/', '', $name) ?? '';

        $aliases = [
            'leeds' => 'leedsunited',
            'mancity' => 'manchestercity',
            'manutd' => 'manchesterunited',
            'manunited' => 'manchesterunited',
            'spurs' => 'tottenhamhotspur',
            'tottenham' => 'tottenhamhotspur',
            'wolves' => 'wolverhamptonwanderers',
            'wolverhampton' => 'wolverhamptonwanderers',
            'newcastle' => 'newcastleunited',
            'westham' => 'westhamunited',
            'atletico' => 'atleticomadrid',
            'atleticodemadrid' => 'atleticomadrid',
            'athleticbilbao' => 'athleticclub',
            'psg' => 'parissaintgermain',
            'paris' => 'parissaintgermain',
            'bayernmunchen' => 'bayernmunich',
            'dortmund' => 'borussiadortmund',
            'internazionale' => 'inter',
            'intermilan' => 'inter',
            'milan' => 'acmilan',

            // African clubs and common spelling variants.
            'crbelouizdad' => 'crbelouizdad',
            'chababbelouizdad' => 'crbelouizdad',
            'shababbelouizdad' => 'crbelouizdad',
            'asmaniemaunion' => 'maniemaunion',
            'maniemaunion' => 'maniemaunion',
            'asmaniemmaunion' => 'maniemaunion',
            'maniemmaunion' => 'maniemaunion',
            'asmaniemunion' => 'maniemaunion',
            'maniemunion' => 'maniemaunion',
            'horoyaac' => 'horoya',
            'horoya' => 'horoya',
            'maghrebfes' => 'maghrebfes',
            'maghrebdefes' => 'maghrebfes',
            'simba' => 'simba',
            'rsbberkane' => 'rsberkane',
            'renaissanceberkane' => 'rsberkane',
            'renaissancesportiveberkane' => 'rsberkane',
            'rsberkane' => 'rsberkane',
            'alahli' => 'alahli',
            'alahlijeddah' => 'alahli',
            'alahlisaudi' => 'alahli',
            'qadsiyah' => 'alqadsiah',
            'qadisiya' => 'alqadsiah',
            'alqadisiya' => 'alqadsiah',
            'alqadsiyah' => 'alqadsiah',
            'qadsiah' => 'alqadsiah',
            'alqadsiah' => 'alqadsiah',
            'elzamalek' => 'zamalek',
            'zamalek' => 'zamalek',
            'racingdesantander' => 'racingsantander',
            'racingclubdesantander' => 'racingsantander',
            'realracingclubdesantander' => 'racingsantander',
            'youngafricans' => 'youngafricans',

            'esperancest' => 'esperancetunis',
            'estunis' => 'esperancetunis',
            'petroluanda' => 'petrodeluanda',
            'petroatletico' => 'petrodeluanda',
            'alahlly' => 'alahly',
        ];

        return $aliases[$name] ?? $name;
    }

    /**
     * Accept only close spelling variants. Fixture uniqueness is checked later.
     */
    private function teamNamesMatch(string $sourceName, string $apiName): bool
    {
        $source = $this->normalizeTeamName($sourceName);
        $api = $this->normalizeTeamName($apiName);

        if ($source === '' || $api === '') {
            return false;
        }

        if ($source === $api) {
            return true;
        }

        similar_text($source, $api, $percentage);

        return strlen($source) >= 7
            && strlen($api) >= 7
            && $percentage >= 92;
    }

    /**
     * توحيد اسم البطولة.
     */
    private function normalizeCompetitionName(string $name): string
    {
        $name = Str::ascii($name);
        $name = strtolower(trim($name));
        $name = preg_replace('/\\b(group stage|semi finals|semi final|quarter finals|quarter final|round of 16)\\b/', ' ', $name) ?? $name;

        return preg_replace('/[^a-z0-9]/', '', $name) ?? '';
    }

    /**
     * Public identity normalizer for safe import-time competition checks.
     */
    public function normalizeCompetitionIdentityForImport(string $name): string
    {
        return $this->normalizeCompetitionName($name);
    }

    /**
     * Resolve known Arabic Tvsiir competition labels to official API-Football
     * competition identities. Logos use the documented API-Football league IDs.
     */
    public function resolveCompetitionFromSourceName(?string $sourceName): ?array
    {
        $source = trim((string) $sourceName);

        if ($source === '') {
            return null;
        }

        // French domestic cup (including Arabic source labels such as "كأس فرنسا – دور الـ...").
        if (mb_stripos($source, 'كأس فرنسا') !== false || mb_stripos($source, 'كاس فرنسا') !== false || mb_stripos($source, 'Coupe de France') !== false) {
            return [
                'name' => 'Coupe de France',
                'country' => 'France',
                'flag' => null,
                'logo' => 'https://media.api-sports.io/football/leagues/66.png',
                'competition_type' => 'domestic',
            ];
        }

        $known = [
            [
                'contains' => ['دوري الدوري الإنجليزي', 'الدوري الإنجليزي', 'الدوري الانجليزي', 'الدوري الممتاز الانجليزي'],
                'name' => 'Premier League',
                'country' => 'England',
                'logo' => 'https://media.api-sports.io/football/leagues/39.png',
                'type' => 'domestic',
            ],
            [
                'contains' => ['دوري الدوري الإسباني', 'الدوري الإسباني', 'الدوري الاسباني'],
                'name' => 'La Liga',
                'country' => 'Spain',
                'logo' => 'https://media.api-sports.io/football/leagues/140.png',
                'type' => 'domestic',
            ],
            [
                'contains' => ['دوري الدوري الإيطالي', 'الدوري الإيطالي', 'الدوري الايطالي'],
                'name' => 'Serie A',
                'country' => 'Italy',
                'logo' => 'https://media.api-sports.io/football/leagues/135.png',
                'type' => 'domestic',
            ],
            [
                'contains' => ['دوري الدوري الألماني', 'الدوري الألماني', 'الدوري الالماني'],
                'name' => 'Bundesliga',
                'country' => 'Germany',
                'logo' => 'https://media.api-sports.io/football/leagues/78.png',
                'type' => 'domestic',
            ],
            [
                'contains' => ['دوري الدوري الفرنسي', 'الدوري الفرنسي'],
                'name' => 'Ligue 1',
                'country' => 'France',
                'logo' => 'https://media.api-sports.io/football/leagues/61.png',
                'type' => 'domestic',
            ],
            [
                'contains' => ['الدوري البرتغالي', 'دوري البرتغال'],
                'name' => 'Primeira Liga',
                'country' => 'Portugal',
                'logo' => 'https://media.api-sports.io/football/leagues/94.png',
                'type' => 'domestic',
            ],
            [
                'contains' => ['الدوري الهولندي', 'دوري هولندا'],
                'name' => 'Eredivisie',
                'country' => 'Netherlands',
                'logo' => 'https://media.api-sports.io/football/leagues/88.png',
                'type' => 'domestic',
            ],
            [
                'contains' => ['دوري الكونفدرالية الافريقية', 'الكونفدرالية الافريقية', 'كأس الكونفدرالية الافريقية'],
                'name' => 'CAF Confederation Cup',
                'country' => 'Africa',
                'type' => 'international',
            ],
            [
                'contains' => ['دوري دوري أبطال أفريقيا', 'دوري أبطال أفريقيا', 'دوري ابطال افريقيا', 'أبطال أفريقيا'],
                'name' => 'CAF Champions League',
                'country' => 'Africa',
                'logo' => 'https://media.api-sports.io/football/leagues/12.png',
                'type' => 'international',
            ],
            [
                'contains' => ['دوري الدوري المغربي', 'الدوري المغربي', 'البطولة الاحترافية المغربية', 'البطولة الاحترافية'],
                'name' => 'Botola Pro',
                'country' => 'Morocco',
                'type' => 'domestic',
            ],
            [
                'contains' => ['دوري كأس السوبر السعودي', 'كأس السوبر السعودي', 'السوبر السعودي'],
                'name' => 'Saudi Super Cup',
                'country' => 'Saudi Arabia',
                'logo' => 'https://media.api-sports.io/football/leagues/536.png',
                'type' => 'domestic',
            ],
            [
                'contains' => ['الدوري السعودي', 'دوري روشن السعودي', 'دوري روشن'],
                'name' => 'Saudi Pro League',
                'country' => 'Saudi Arabia',
                'logo' => 'https://media.api-sports.io/football/leagues/307.png',
                'type' => 'domestic',
            ],
            [
                'contains' => ['الدوري المصري', 'الدوري المصري الممتاز'],
                'name' => 'Egyptian Premier League',
                'country' => 'Egypt',
                'type' => 'domestic',
            ],
            [
                // Not "كأس السوبر المصري" or "كأس عاصمة مصر": those are other cups.
                'contains' => ['كأس مصر', 'كاس مصر'],
                'name' => 'Egypt Cup',
                'country' => 'Egypt',
                'type' => 'domestic',
            ],
            [
                'contains' => ['الدوري الجزائري', 'الرابطة المحترفة الجزائرية'],
                'name' => 'Algerian Ligue 1',
                'country' => 'Algeria',
                'type' => 'domestic',
            ],
            [
                'contains' => ['الدوري التركي', 'السوبر ليغ التركي'],
                'name' => 'Süper Lig',
                'country' => 'Türkiye',
                'type' => 'domestic',
            ],
            [
                'contains' => ['الدوري الأمريكي', 'الدوري الامريكي'],
                'name' => 'Major League Soccer',
                'country' => 'USA',
                'type' => 'domestic',
            ],
        ];

        foreach ($known as $competition) {
            foreach ($competition['contains'] as $phrase) {
                if (mb_stripos($source, $phrase) !== false) {
                    $officialName = $competition['name'];

                    if (
                        $competition['name'] === 'CAF Champions League'
                        && (mb_stripos($source, 'المجموعات') !== false)
                    ) {
                        $officialName .= ' - Group Stage';
                    }

                    if (
                        $competition['name'] === 'Saudi Super Cup'
                        && (mb_stripos($source, 'نصف النهائي') !== false)
                    ) {
                        $officialName .= ' - Semi-finals';
                    }

                    return [
                        'name' => $officialName,
                        'country' => $competition['country'],
                        'flag' => null,
                        'logo' => $competition['logo'] ?? null,
                        'competition_type' => $competition['type'],
                    ];
                }
            }
        }

        return null;
    }

    /**
     * البحث عن Fixture كامل بالتاريخ والفريقين.
     * لا يرجع بيانات البطولة إلا عند وجود تطابق مؤكد.
     */
    public function findFixtureForTeamsOnDate(
        string $date,
        string $homeName,
        string $awayName,
        ?string $competitionName = null
    ): ?array {
        $fixtures = $this->getFixturesAroundDate($date);

        if (empty($fixtures)) {
            Log::warning('API-Football fixture match: no fixtures loaded for date window', [
                'date' => $date,
                'home' => $homeName,
                'away' => $awayName,
            ]);

            return null;
        }

        if (
            $this->normalizeTeamName($homeName) === '' ||
            $this->normalizeTeamName($awayName) === ''
        ) {
            return null;
        }

        $candidates = [];

        foreach ($fixtures as $fixture) {
            $apiHome = (string) data_get($fixture, 'teams.home.name', '');
            $apiAway = (string) data_get($fixture, 'teams.away.name', '');

            // Team pair + date is the primary identity. Source competition
            // labels often include group/round suffixes or use translated names.
            $sameOrder = $this->teamNamesMatch($homeName, $apiHome)
                && $this->teamNamesMatch($awayName, $apiAway);
            $reversedOrder = $this->teamNamesMatch($homeName, $apiAway)
                && $this->teamNamesMatch($awayName, $apiHome);

            if ($sameOrder || $reversedOrder) {
                $candidates[] = $fixture;
            }
        }

        if (count($candidates) === 1) {
            return $candidates[0];
        }

        if (count($candidates) > 1 && $competitionName) {
            $wantedCompetition = $this->normalizeCompetitionName($competitionName);

            if ($wantedCompetition !== '') {
                $competitionMatches = array_values(array_filter(
                    $candidates,
                    function ($candidate) use ($wantedCompetition) {
                        $apiCompetition = $this->normalizeCompetitionName(
                            (string) data_get($candidate, 'league.name', '')
                        );

                        return $apiCompetition !== '' && (
                            $apiCompetition === $wantedCompetition ||
                            str_contains($apiCompetition, $wantedCompetition) ||
                            str_contains($wantedCompetition, $apiCompetition)
                        );
                    }
                ));

                if (count($competitionMatches) === 1) {
                    return $competitionMatches[0];
                }
            }
        }

        // Never guess when the same team pair has multiple fixtures in the
        // date window. Log the ambiguity for diagnosis instead.
        Log::warning('API-Football fixture match was not unique', [
            'date' => $date,
            'home' => $homeName,
            'away' => $awayName,
            'competition' => $competitionName,
            'candidate_count' => count($candidates),
            'candidate_leagues' => array_values(array_unique(array_map(
                fn ($candidate) => (string) data_get($candidate, 'league.name', ''),
                $candidates
            ))),
        ]);

        return null;
    }

    /**
     * البحث عن Fixture ID بالتاريخ والفريقين.
     * نحافظ على هذه الدالة حتى لا يتغير استعمالها في بقية المشروع.
     */
    public function findFixtureIdForTeamsOnDate(
        string $date,
        string $homeName,
        string $awayName,
        ?string $competitionName = null
    ): ?int {
        $fixture = $this->findFixtureForTeamsOnDate(
            $date,
            $homeName,
            $awayName,
            $competitionName
        );

        $fixtureId = $fixture['fixture']['id'] ?? null;

        return $fixtureId ? (int) $fixtureId : null;
    }
}
