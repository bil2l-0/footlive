<?php

namespace App\Services;


use App\Models\PendingMatch;
use App\Models\MatchGame;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Carbon;
use DOMDocument;
use DOMXPath;
use DOMNode;
use Throwable;

class TvsiirMatchImporter
{
    private array $competitionTranslations = [
        'الدوري الإنجليزي' => 'Premier League',
        'الدوري الانجليزي' => 'Premier League',
        'الدوري الإسباني' => 'La Liga',
        'الدوري الاسباني' => 'La Liga',
        'الدوري الإيطالي' => 'Serie A',
        'الدوري الايطالي' => 'Serie A',
        'الدوري الألماني' => 'Bundesliga',
        'الدوري الالماني' => 'Bundesliga',
        'الدوري الفرنسي' => 'Ligue 1',
        'الدوري المصري الممتاز' => 'Egyptian Premier League',
        'الدوري المغربي' => 'Botola Pro',
        'البطولة الاحترافية المغربية' => 'Botola Pro',
        'دوري أبطال أفريقيا المجموعات' => 'CAF Champions League',
        'دوري أبطال أفريقيا' => 'CAF Champions League',
        'دوري ابطال افريقيا' => 'CAF Champions League',
        'دوري أبطال أوروبا' => 'UEFA Champions League',
        'دوري ابطال اوروبا' => 'UEFA Champions League',
        'الدوري الأوروبي' => 'UEFA Europa League',
        'الدوري الاوروبي' => 'UEFA Europa League',
        'دوري المؤتمر الأوروبي' => 'UEFA Conference League',
        'كأس الكونفدرالية الأفريقية' => 'CAF Confederation Cup',
        'كأس الكونفدرالية الافريقية' => 'CAF Confederation Cup',
        'كأس أمم أفريقيا' => 'Africa Cup of Nations',
        'كأس العالم للأندية' => 'FIFA Club World Cup',
        'كأس العالم' => 'FIFA World Cup',

        'Ã˜Â§Ã™â€žÃ˜Â¯Ã™Ë†Ã˜Â±Ã™Å  Ã˜Â§Ã™â€žÃ™â€¦Ã˜ÂµÃ˜Â±Ã™Å ' => 'Egyptian Premier League',
        'Ã˜Â§Ã™â€žÃ˜Â¯Ã™Ë†Ã˜Â±Ã™Å  Ã˜Â§Ã™â€žÃ˜Â¥Ã™â€ Ã˜Â¬Ã™â€žÃ™Å Ã˜Â²Ã™Å ' => 'Premier League',
        'Ã˜Â§Ã™â€žÃ˜Â¯Ã™Ë†Ã˜Â±Ã™Å  Ã˜Â§Ã™â€žÃ˜Â¥Ã˜Â³Ã˜Â¨Ã˜Â§Ã™â€ Ã™Å ' => 'La Liga',
        'Ã˜Â§Ã™â€žÃ˜Â¯Ã™Ë†Ã˜Â±Ã™Å  Ã˜Â§Ã™â€žÃ˜Â¥Ã™Å Ã˜Â·Ã˜Â§Ã™â€žÃ™Å ' => 'Serie A',
        'Ã˜Â§Ã™â€žÃ˜Â¯Ã™Ë†Ã˜Â±Ã™Å  Ã˜Â§Ã™â€žÃ˜Â£Ã™â€žÃ™â€¦Ã˜Â§Ã™â€ Ã™Å ' => 'Bundesliga',
        'Ã˜Â§Ã™â€žÃ˜Â¯Ã™Ë†Ã˜Â±Ã™Å  Ã˜Â§Ã™â€žÃ™ÂÃ˜Â±Ã™â€ Ã˜Â³Ã™Å ' => 'Ligue 1',
        'Ã˜Â§Ã™â€žÃ˜Â¯Ã™Ë†Ã˜Â±Ã™Å  Ã˜Â§Ã™â€žÃ˜Â£Ã™Ë†Ã˜Â±Ã™Ë†Ã˜Â¨Ã™Å ' => 'UEFA Europa League',
        'Ã˜Â¯Ã™Ë†Ã˜Â±Ã™Å  Ã˜Â£Ã˜Â¨Ã˜Â·Ã˜Â§Ã™â€ž Ã˜Â£Ã™Ë†Ã˜Â±Ã™Ë†Ã˜Â¨Ã˜Â§' => 'UEFA Champions League',
        'Ã˜Â¯Ã™Ë†Ã˜Â±Ã™Å  Ã˜Â£Ã˜Â¨Ã˜Â·Ã˜Â§Ã™â€ž Ã˜Â§Ã™Ë†Ã˜Â±Ã™Ë†Ã˜Â¨Ã˜Â§' => 'UEFA Champions League',
        'Ã˜Â¯Ã™Ë†Ã˜Â±Ã™Å  Ã˜Â§Ã™â€¦Ã˜Â¤Ã˜ÂªÃ™â€¦Ã˜Â± Ã˜Â§Ã™â€žÃ˜Â£Ã™Ë†Ã˜Â±Ã™Ë†Ã˜Â¨Ã™Å ' => 'UEFA Conference League',
        'Ã™Æ’Ã˜Â£Ã˜Â³ Ã˜Â§Ã™â€žÃ˜Â¹Ã˜Â§Ã™â€žÃ™â€¦' => 'FIFA World Cup',
        'Ã™Æ’Ã˜Â£Ã˜Â³ Ã˜Â£Ã™â€¦Ã™â€¦ Ã˜Â£Ã™ÂÃ˜Â±Ã™Å Ã™â€šÃ™Å Ã˜Â§' => 'Africa Cup of Nations',

        'Ã˜Â§Ã™â€žÃ˜Â¯Ã™Ë†Ã˜Â±Ã™Å  Ã˜Â§Ã™â€žÃ™â€¦Ã˜ÂºÃ˜Â±Ã˜Â¨Ã™Å ' => 'Botola Pro',
        'Ã˜Â§Ã™â€žÃ˜Â¨Ã˜Â·Ã™Ë†Ã™â€žÃ˜Â© Ã˜Â§Ã™â€žÃ˜Â§Ã˜Â­Ã˜ÂªÃ˜Â±Ã˜Â§Ã™ÂÃ™Å Ã˜Â© Ã˜Â§Ã™â€žÃ™â€¦Ã˜ÂºÃ˜Â±Ã˜Â¨Ã™Å Ã˜Â©' => 'Botola Pro',
        'Ã˜Â§Ã™â€žÃ˜Â¨Ã˜Â·Ã™Ë†Ã™â€žÃ˜Â© Ã˜Â§Ã™â€žÃ˜Â§Ã˜Â­Ã˜ÂªÃ˜Â±Ã˜Â§Ã™ÂÃ™Å Ã˜Â©' => 'Botola Pro',
    ];

    public function __construct(
        private ApiFootballService $apiFootball
    ) {
    }

    private array $knownTeamNames = [
        'Ã˜Â¨Ã˜ÂªÃ˜Â±Ã™Ë†Ã˜Â¬Ã˜Âª' => 'Petrojet',
        'Ã˜Â¨Ã™Å Ã˜Â±Ã˜Â§Ã™â€¦Ã™Å Ã˜Â¯Ã˜Â²' => 'Pyramids',
        'Ã˜Â£Ã™Ë†Ã™â€žÃ™â€¦Ã˜Â¨Ã™Å Ã™Æ’ Ã™â€¦Ã˜Â§Ã˜Â±Ã˜Â³Ã™Å Ã™â€žÃ™Å Ã˜Â§' => 'Olympique de Marseille',
        'Ã˜Â³Ã™Å Ã™â€žÃ˜ÂªÃ˜Â§ Ã™ÂÃ™Å Ã˜Â¬Ã™Ë†' => 'Celta Vigo',
        'Ã™Å Ã˜Â§Ã˜ÂºÃ™Å Ã™Å Ã™â€žÃ™Ë†Ã™â€ Ã™Å Ã˜Â§ Ã˜Â¨Ã™Å Ã˜Â§Ã™Ë†Ã™Å Ã˜Â³Ã˜ÂªÃ™Ë’' => 'Jagiellonia',
        'Ã™Æ’Ã˜Â±Ã™Å Ã˜Â³Ã˜ÂªÃ˜Â§Ã™â€ž Ã˜Â¨Ã˜Â§Ã™â€žÃ˜Â§Ã˜Â³' => 'Crystal Palace',
        'Ã™â€¡Ã˜Â¨Ã™Ë†Ã˜Â¹Ã™Å Ã™â€ž Ã˜Â¨Ã™Â¦Ã˜Â± Ã˜Â³Ã˜Â¨Ã˜Â¹' => 'Hapoel Beer Sheva',
        'Ã™Å Ã™Ë†Ã™ÂÃ™â€ Ã˜ÂªÃ™Ë†Ã˜Â³' => 'Juventus',
        'Ã˜ÂºÃ˜Â²Ã™â€ž Ã˜Â§Ã™â€¦Ã˜Â­Ã™â€žÃ˜Â©' => 'Ghazl El Mehalla',
        'Ã˜Â§Ã™â€žÃ˜Â£Ã™â€¡Ã™â€žÃ™Å ' => 'Al Ahly SC',
        'Ã˜Â¨Ã˜Â§Ã™Å Ã˜Â± Ã™â€žÃ™Å Ã™ÂÃ˜Â±Ã™Æ’Ã™Ë†Ã˜Â²Ã™â€ ' => 'Bayer Leverkusen',
        'Ã˜Â¨Ã˜Â´Ã™Æ’Ã˜ÂªÃ˜Â§Ã˜Â´' => 'Besiktas',
        'Ã™â€¦Ã™Å Ã™â€žÃ˜Â§Ã™â€ ' => 'AC Milan',
        'Ã˜Â³Ã™â€ Ã˜Â¯Ã˜Â±Ã™â€žÃ˜Â§Ã™â€ Ã˜Â¯' => 'Sunderland',
        'Ã˜Â·Ã˜Â±Ã˜Â§Ã˜Â¨Ã˜Â²Ã™Ë†Ã™â€  Ã˜Â³Ã˜Â¨Ã™Ë†Ã˜Â±' => 'Trabzonspor',
        'Ã™Å Ã˜Â§Ã˜Â¨Ã™â€žÃ™Ë†Ã™â€ Ã™Æ’' => 'Jablonec 97',
        'Ã˜Â¨Ã˜Â±Ã˜Â§Ã™Å Ã˜ÂªÃ™Ë†Ã™â€ ' => 'Brighton',
        'Ã™â€¦Ã™Ë†Ã™â€ Ã˜Â§Ã™Æ’Ã™Ë†' => 'Monaco',
    ];

    public function import(): array
    {
        $pages = [
            'today' => 'https://tvsiir.co/today-matches/',
            'tomorrow' => 'https://tvsiir.co/tomorrow-matches/',
        ];

        $result = [
            'found' => 0,
            'imported' => 0,
            'updated' => 0,
            'skipped' => 0,
            'skipped_finished' => 0,
            'skipped_reviewed' => 0,
            'fallback_team_names' => 0,
            'deleted' => 0,
            'errors' => [],
            'competition_diagnostics' => [],
        ];

        $seenExternalIds = [];
        $cleanupSafe = true;
        $verifiedPages = 0;

        foreach ($pages as $day => $url) {
            try {
                $response = Http::retry(3, 1500)
                 ->timeout(45)
                    ->withHeaders([
                        'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120 Safari/537.36',
                        'Accept-Language' => 'ar,en;q=0.9',
                    ])
                    ->get($url);

                if (!$response->successful()) {
                    $cleanupSafe = false;

                    $result['errors'][] =
                        "Could not fetch {$day} matches. HTTP {$response->status()}";

                    continue;
                }

                libxml_use_internal_errors(true);

                $dom = new DOMDocument('1.0', 'UTF-8');

                $loaded = $dom->loadHTML(
                    '<?xml encoding="UTF-8">' . $response->body()
                );

                if (!$loaded) {
                    $cleanupSafe = false;
                    $result['errors'][] = "Could not parse {$day} page.";
                    continue;
                }

                $xpath = new DOMXPath($dom);

                $cards = $xpath->query(
                    "//div[contains(concat(' ', normalize-space(@class), ' '), ' AY_Match ')]"
                );

                if (!$cards || $cards->length === 0) {
                    $cleanupSafe = false;

                    $result['errors'][] =
                        "No match cards found on {$day} page. Deletion cancelled.";

                    continue;
                }

                $verifiedPages++;

                foreach ($cards as $card) {
                    $result['found']++;

                    $externalId = trim($card->getAttribute('id'));

                    try {
                        if (!preg_match('/^m-\d+$/', $externalId)) {
                            $cleanupSafe = false;
                            $result['skipped']++;

                            $result['errors'][] =
                                "Invalid match ID found on {$day} page.";

                            continue;
                        }

                        // نسجل ID قبل أي معالجة أخرى.
                        $seenExternalIds[] = $externalId;

                        $classes = ' ' . $card->getAttribute('class') . ' ';

                        // المباريات المنتهية تبقى محفوظة.
                        if (
                            str_contains($classes, ' finished ') ||
                            str_contains($classes, ' ended ')
                        ) {
                            $result['skipped']++;
                            $result['skipped_finished']++;
                            continue;
                        }

                        $start = trim($card->getAttribute('data-start'));

                        if (!$start) {
                            $cleanupSafe = false;
                            $result['skipped']++;

                            $result['errors'][] =
                                "{$externalId}: missing match date.";

                            continue;
                        }

                        $startsAt = Carbon::parse($start)->utc();

                        $homeSourceName = $this->getText(
                            $xpath,
                            ".//*[contains(concat(' ', normalize-space(@class), ' '), ' TM1 ')]//*[contains(concat(' ', normalize-space(@class), ' '), ' TM_Name ')]",
                            $card
                        );

                        $awaySourceName = $this->getText(
                            $xpath,
                            ".//*[contains(concat(' ', normalize-space(@class), ' '), ' TM2 ')]//*[contains(concat(' ', normalize-space(@class), ' '), ' TM_Name ')]",
                            $card
                        );

                        if (!$homeSourceName || !$awaySourceName) {
                            $cleanupSafe = false;
                            $result['skipped']++;

                            $result['errors'][] =
                                "{$externalId}: missing team name.";

                            continue;
                        }

                        $link = $xpath->query(".//a[@href]", $card)->item(0);

                        if (!$link) {
                            $cleanupSafe = false;
                            $result['skipped']++;

                            $result['errors'][] =
                                "{$externalId}: missing match link.";

                            continue;
                        }

                        $sourceUrl = trim($link->getAttribute('href'));

                        if (!$sourceUrl) {
                            $cleanupSafe = false;
                            $result['skipped']++;

                            $result['errors'][] =
                                "{$externalId}: empty match link.";

                            continue;
                        }

                        if (str_starts_with($sourceUrl, '//')) {
                            $sourceUrl = 'https:' . $sourceUrl;
                        } elseif (!str_starts_with($sourceUrl, 'http')) {
                            $sourceUrl = 'https://tvsiir.co/' . ltrim($sourceUrl, '/');
                        }

                        $host = strtolower(parse_url($sourceUrl, PHP_URL_HOST) ?? '');

                        $parsedUrl = parse_url($sourceUrl);

                        $host = strtolower($parsedUrl['host'] ?? '');
                        $scheme = strtolower($parsedUrl['scheme'] ?? '');
                        
                        $allowedHosts = [
                            'tvsiir.co',
                            'www.tvsiir.co',
                            'tvsiiir.co',
                            'www.tvsiiir.co',
                            'siiiir.kora-live.app',
                        ];
                        
                        $isAllowedHost = in_array($host, $allowedHosts, true);
                        $isHttps = $scheme === 'https';
                        
                        $isValidMatchPath =
                            str_starts_with($parsedUrl['path'] ?? '', '/matches/')
                            || (
                                $host === 'siiiir.kora-live.app'
                                && !empty($parsedUrl['query'])
                                && preg_match('/(?:^|&)m=\d+(?:&|$)/', $parsedUrl['query'])
                            );
                        
                        if (!$isAllowedHost || !$isHttps || !$isValidMatchPath) {
                            Log::warning('Tvsiir unexpected match URL', [
                                'external_id' => $externalId,
                                'source_url' => $sourceUrl,
                                'host' => $host,
                            ]);
                        
                            $cleanupSafe = false;
                            $result['skipped']++;
                        
                            $result['errors'][] =
                                "{$externalId}: unexpected source URL.";
                        
                            continue;
                        }

                        if ($host === 'siiiir.kora-live.app') {
                       $slugNames = [
                           'home' => $this->knownTeamNames[$homeSourceName]
                               ?? $this->formatEnglishName($homeSourceName)
                               ?? $homeSourceName,
                   
                           'away' => $this->knownTeamNames[$awaySourceName]
                               ?? $this->formatEnglishName($awaySourceName)
                               ?? $awaySourceName,
                       ];
                   } else {
                       $slugNames = $this->getEnglishTeamNames(
                           $sourceUrl,
                           $homeSourceName,
                           $awaySourceName
                       );
                   }
                   
                   if (!$slugNames) {
                       // Keep the fixture in Pending Matches even when the source
                       // URL no longer contains English team slugs. The source
                       // team labels are still valid names for manual review.
                       $slugNames = [
                           'home' => $homeSourceName,
                           'away' => $awaySourceName,
                       ];
                       $result['fallback_team_names']++;

                       Log::warning(
                           'Tvsiir team-name slug unavailable; using source labels',
                           [
                               'external_id' => $externalId,
                               'source_url' => $sourceUrl,
                               'home' => $homeSourceName,
                               'away' => $awaySourceName,
                           ]
                       );
                   }

                        $homeLogo = $this->getLogo(
                            $xpath,
                            ".//*[contains(concat(' ', normalize-space(@class), ' '), ' TM1 ')]//*[contains(concat(' ', normalize-space(@class), ' '), ' TM_Logo ')]//img",
                            $card
                        );

                        $awayLogo = $this->getLogo(
                            $xpath,
                            ".//*[contains(concat(' ', normalize-space(@class), ' '), ' TM2 ')]//*[contains(concat(' ', normalize-space(@class), ' '), ' TM_Logo ')]//img",
                            $card
                        );

                        $sourceTitle = $link->getAttribute('title');

                        $competitionSourceName =
                            $this->getCompetitionSourceName($sourceTitle, $sourceUrl);

                        $competitionName =
                            $this->translateCompetition($competitionSourceName);

                        $existing = PendingMatch::where(
                            'external_id',
                            $externalId
                        )->first();

                        // المباريات المقبولة لا نعيد تعديل بياناتها.
                        if ($existing && $existing->review_status !== 'pending') {
                            $existing->update([
                                'last_seen_at' => now(),
                            ]);

                            $result['skipped']++;
                            $result['skipped_reviewed']++;
                            continue;
                        }

                        // Match the pending fixture with API-Football and use its
                        // competition name, logo, country and flag as the authority.
                        $fixtureDate = $startsAt->copy()
                            ->timezone('Africa/Casablanca')
                            ->toDateString();

                        $apiFixture = $this->apiFootball->findFixtureForTeamsOnDate(
                            $fixtureDate,
                            $slugNames['home'],
                            $slugNames['away'],
                            $competitionName
                        );

                        $apiLeague = $apiFixture['league'] ?? [];
                        $apiFixtureId = (int) data_get($apiFixture, 'fixture.id', 0);

                        $competitionName = trim((string) (
                            $apiLeague['name']
                            ?? $competitionName
                            ?? $competitionSourceName
                            ?? ''
                        )) ?: null;

                        $competitionLogo = $apiLeague['logo'] ?? null;
                        $competitionCountry = $apiLeague['country'] ?? null;
                        $competitionFlag = $apiLeague['flag'] ?? null;

                        $leagueCountry = strtolower(trim((string) $competitionCountry));
                        $internationalCountries = [
                            '', 'world', 'international', 'europe', 'asia',
                            'africa', 'south america', 'north america', 'oceania',
                        ];
                        $competitionType = in_array($leagueCountry, $internationalCountries, true)
                            ? 'international'
                            : 'domestic';

                        $apiCompetitionData = $apiFixtureId > 0 ? [
                            'fixture_id' => $apiFixtureId,
                            'name' => $competitionName,
                            'logo' => $competitionLogo,
                            'country' => $competitionCountry,
                            'flag' => $competitionFlag,
                            'competition_type' => $competitionType,
                        ] : null;

                        $result['competition_diagnostics'][] = [
                            'external_id' => $externalId,
                            'competition' => $competitionName,
                            'diagnostic' => [
                                'source' => $apiFixtureId > 0 ? 'api_football' : 'tvsiir',
                                'status' => $apiFixtureId > 0 ? 'matched' : 'not_matched',
                                'fixture_id' => $apiFixtureId > 0 ? $apiFixtureId : null,
                                'competition_type' => $competitionType,
                            ],
                        ];

                        $data = [
                            'home_team_name' => $slugNames['home'],
                            'away_team_name' => $slugNames['away'],
                            'home_team_source_name' => $homeSourceName,
                            'away_team_source_name' => $awaySourceName,
                            'home_team_logo' => $homeLogo,
                            'away_team_logo' => $awayLogo,
                            'competition_name' => $competitionName,
                            'competition_source_name' => $competitionSourceName,
                            'competition_logo' => $competitionLogo,
                            'country' => $competitionCountry,
                            'country_flag' => $competitionFlag,
                            'competition_type' => $competitionType,
                            'starts_at' => $startsAt,
                            'source_url' => $sourceUrl,
                            'last_seen_at' => now(),
                            'raw_data' => array_merge(
                                $existing && is_array($existing->raw_data) ? $existing->raw_data : [],
                                [
                                    'source' => 'tvsiir',
                                    'day_page' => $day,
                                    'source_title' => $sourceTitle,
                                    'competition_source' => $apiFixtureId > 0 ? 'api_football' : 'tvsiir',
                                    'api_competition' => $apiCompetitionData,
                                ]
                            ),
                        ];

                        if ($existing) {
                            $existing->update($data);
                            $result['updated']++;
                        } else {
                            PendingMatch::create(array_merge(
                                $data,
                                [
                                    'external_id' => $externalId,
                                    'review_status' => 'pending',
                                ]
                            ));

                            $result['imported']++;
                        }

                    } catch (Throwable $e) {
                        $cleanupSafe = false;
                        $result['skipped']++;

                        $result['errors'][] =
                            $externalId . ': ' . $e->getMessage();

                        Log::error(
                            'Tvsiir match import error',
                            [
                                'external_id' => $externalId,
                                'message' => $e->getMessage(),
                            ]
                        );
                    }
                }

                libxml_clear_errors();

            } catch (Throwable $e) {
                $cleanupSafe = false;

                $result['errors'][] =
                    $day . ': ' . $e->getMessage();

                Log::error('Tvsiir page import error', [
                    'day' => $day,
                    'message' => $e->getMessage(),
                ]);
            }
        }

        /*
         * الحذف يتم فقط إذا تأكدنا من قراءة الصفحتين
         * وجميع الكروت بدون أخطاء.
         */
        if ($cleanupSafe && $verifiedPages === count($pages)) {
            try {
                $seenExternalIds = array_values(
                    array_unique($seenExternalIds)
                );

                $now = Carbon::now('UTC');

                $todayStart = Carbon::today('UTC')->startOfDay();
                $tomorrowEnd = Carbon::tomorrow('UTC')->endOfDay();

                DB::transaction(function () use (
                    $seenExternalIds,
                    $now,
                    $todayStart,
                    $tomorrowEnd,
                    &$result
                ) {
                    $missingMatches = PendingMatch::where(function ($query) {
                        $query->where('source_url', 'like', '%tvsiir.co/%')
                            ->orWhere('source_url', 'like', '%tvsiiir.co/%')
                            ->orWhere('source_url', 'like', '%siiiir.kora-live.app/%');
                    })
                    ->whereBetween('starts_at', [
                        $todayStart,
                        $tomorrowEnd,
                    ])
                    ->where('starts_at', '>', $now)
                    ->whereNotIn('external_id', $seenExternalIds)
                    ->lockForUpdate()
                    ->get();

                    foreach ($missingMatches as $pending) {
                        $matchGameId = $pending->match_game_id;

                        /*
                         * حذف المباراة المرتبطة فقط إذا كانت
                         * مربوطة بسجل PendingMatch ديال Tvsiir.
                         */
                        if ($matchGameId) {
                            $matchGame = MatchGame::whereKey(
                                $matchGameId
                            )->lockForUpdate()->first();

                            if ($matchGame) {
                                $matchGame->delete();
                            }
                        }

                        $externalId = $pending->external_id;

                        $pending->delete();

                        $result['deleted']++;

                        Log::info(
                            'Tvsiir upcoming missing match permanently deleted',
                            [
                                'external_id' => $externalId,
                                'match_game_id' => $matchGameId,
                            ]
                        );
                    }
                });

            } catch (Throwable $e) {
                $result['errors'][] =
                    'Deletion error: ' . $e->getMessage();

                Log::error(
                    'Tvsiir missing matches deletion failed',
                    [
                        'message' => $e->getMessage(),
                    ]
                );
            }
        } else {
            $result['errors'][] =
                'Deletion cancelled because source verification was incomplete.';
        }

        return $result;
    }

    private function getText(
        DOMXPath $xpath,
        string $query,
        DOMNode $context
    ): ?string {
        $node = $xpath->query($query, $context)->item(0);

        if (!$node) {
            return null;
        }

        $value = trim($node->textContent);

        return $value !== '' ? $value : null;
    }

    private function getLogo(
        DOMXPath $xpath,
        string $query,
        DOMNode $context
    ): ?string {
        $node = $xpath->query($query, $context)->item(0);

        if (!$node) {
            return null;
        }

        $url = $node->getAttribute('src');

        if (!$url) {
            $url = $node->getAttribute('data-src');
        }

        if (!$url) {
            return null;
        }

        if (str_starts_with($url, '//')) {
            $url = 'https:' . $url;
        } elseif (str_starts_with($url, '/')) {
            $url = 'https://tvsiir.co' . $url;
        }

        return filter_var($url, FILTER_VALIDATE_URL) ? $url : null;
    }

    private function getEnglishTeamNames(
        string $sourceUrl,
        string $homeSourceName,
        string $awaySourceName
    ): ?array {
        $path = parse_url($sourceUrl, PHP_URL_PATH);

        if (!$path) {
            return null;
        }

        $slug = rawurldecode(basename(rtrim($path, '/')));

        $parts = explode('-vs-', $slug, 2);

        if (count($parts) !== 2) {
            return null;
        }

        $homeSlug = $parts[0];
        $awaySlug = $parts[1];

        $awaySlug = preg_replace(
            '/-\d{4}-\d{2}-\d{2}.*$/u',
            '',
            $awaySlug
        ) ?? $awaySlug;

        $suffixPatterns = [
            '/-في-.*$/u',
            '/-Ã™ÂÃ™Å -.*$/u',
        ];

        foreach ($suffixPatterns as $pattern) {
            $awaySlug = preg_replace(
                $pattern,
                '',
                $awaySlug
            ) ?? $awaySlug;
        }

        $home = $this->formatEnglishName($homeSlug);
        $away = $this->formatEnglishName($awaySlug);

        if (!$home || !$away) {
            return null;
        }

        $knownHome = $this->knownTeamNames[$homeSourceName] ?? null;
        $knownAway = $this->knownTeamNames[$awaySourceName] ?? null;

        if (
            $knownHome &&
            $this->normalizeName($knownHome) !== $this->normalizeName($home)
        ) {
            return null;
        }

        if (
            $knownAway &&
            $this->normalizeName($knownAway) !== $this->normalizeName($away)
        ) {
            return null;
        }

        return [
            'home' => $home,
            'away' => $away,
        ];
    }

    private function formatEnglishName(string $name): ?string
    {
        $name = trim(str_replace('-', ' ', $name));

        if (!preg_match('/^[a-zA-Z0-9 .]+$/', $name)) {
            return null;
        }

        $name = ucwords(strtolower($name));

        $specialNames = [
            'Ac Milan' => 'AC Milan',
            'Al Ahly Sc' => 'Al Ahly SC',
            'Fc Porto' => 'FC Porto',
            'Olympique De Marseille' => 'Olympique de Marseille',
            'Bayer Leverkusen' => 'Bayer Leverkusen',
        ];

        return $specialNames[$name] ?? $name;
    }

    private function normalizeName(string $name): string
    {
        return strtolower(
            preg_replace('/[^a-zA-Z0-9]/', '', $name) ?? ''
        );
    }

    private function getCompetitionSourceName(?string $title, ?string $sourceUrl = null): ?string
    {
        // Tvsiir stores Arabic competition names in the match URL after "في".
        $candidates = [];

        if ($title) {
            $candidates[] = html_entity_decode($title, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        if ($sourceUrl) {
            $path = parse_url($sourceUrl, PHP_URL_PATH);
            if ($path) {
                $candidates[] = rawurldecode(basename(rtrim($path, '/')));
            }
        }

        foreach ($candidates as $candidate) {
            $candidate = trim(rawurldecode($candidate));

            if (preg_match('/(?:^|\s)في\s+(.+)$/u', $candidate, $matches)
                || preg_match('/(?:^|-)في-(.+)$/u', $candidate, $matches)) {
                $name = trim($matches[1]);

                // Remove date suffixes such as 2026-12-19 before translating.
                $name = preg_replace('/-\d{4}-\d{2}-\d{2}$/u', '', $name) ?? $name;
                $name = preg_replace('/-?\d+$/u', '', $name) ?? $name;
                $name = trim(str_replace('-', ' ', $name));

                if ($name !== '') {
                    return $name;
                }
            }
        }

        return null;
    }

    private function translateCompetition(?string $name): ?string
    {
        if (!$name) {
            return null;
        }

        $normalized = preg_replace('/[\s\p{P}]+/u', '', trim($name)) ?? '';

        $arabicTranslations = [
            'دوريأبطالأفريقيالمجموعات' => 'CAF Champions League',
            'دوريأبطالأفريقيا' => 'CAF Champions League',
            'كأسالكونفدراليةالأفريقية' => 'CAF Confederation Cup',
            'كأسالعالمللأندية' => 'FIFA Club World Cup',
            'كأسالعالم' => 'FIFA World Cup',
            'الدوريالمصريالممتاز' => 'Egyptian Premier League',
            'الدوريالإنجليزي' => 'Premier League',
            'الدوريالإسباني' => 'La Liga',
            'الدوريالإيطالي' => 'Serie A',
            'الدوريالألماني' => 'Bundesliga',
            'الدوريالفرنسي' => 'Ligue 1',
        ];

        return $arabicTranslations[$normalized]
            ?? $this->competitionTranslations[$name]
            ?? $name;
    }
}
