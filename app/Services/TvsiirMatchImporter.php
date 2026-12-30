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
        // SirTV moved its live match pages to tvsiiir.co (triple "i").
        // Keep the former domain as a fallback in case the new host is unavailable.
        $pages = [
            'today' => [
                'https://tvsiir.live/today-matches/',
                'https://tvsiiir.co/today-matches/',
                'https://tvsiir.co/today-matches/',
            ],
            'tomorrow' => [
                'https://tvsiir.live/tomorrow-matches/',
                'https://tvsiiir.co/tomorrow-matches/',
                'https://tvsiir.co/tomorrow-matches/',
            ],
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
            'link_diagnostics' => [],
            'competition_diagnostics' => [],
        ];

        $seenExternalIds = [];
        $cleanupSafe = true;
        $verifiedPages = 0;

        foreach ($pages as $day => $urls) {
            try {
                $response = null;
                $sourcePageUrl = null;
                $lastFetchError = null;

                foreach ($urls as $url) {
                    try {
                        $candidateResponse = Http::retry(2, 1000)
                            ->timeout(45)
                            ->withHeaders([
                                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/131 Safari/537.36',
                                'Accept-Language' => 'ar,en;q=0.9',
                                'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                            ])
                            ->get($url);

                        if ($candidateResponse->successful()) {
                            $response = $candidateResponse;
                            $sourcePageUrl = $url;
                            break;
                        }

                        $lastFetchError = "HTTP {$candidateResponse->status()} from {$url}";
                    } catch (Throwable $fetchError) {
                        $lastFetchError = $fetchError->getMessage();
                    }
                }

                if (!$response) {
                    $cleanupSafe = false;
                    $result['errors'][] = "Could not fetch {$day} matches. " . ($lastFetchError ?? 'Unknown source error');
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
                        // SirTV occasionally renders a valid match card without
                        // the legacy m-123 ID. Resolve its identity from the
                        // verified match URL below instead of dropping the fixture.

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

                        // Cards may contain team-logo/image links before the actual
                        // fixture link. Select a valid SirTV match URL instead of
                        // blindly taking the first anchor.
                        $link = null;
                        $sourceUrl = null;
                        $allowedHosts = [
                            'tv-siir.live',
                            'www.tv-siir.live',
                            'tvsiir.co',
                            'www.tvsiir.co',
                            'tvsiir.live',
                            'www.tvsiir.live',
                            'tvsiiir.co',
                            'www.tvsiiir.co',
                            'siiiir.kora-live.app',
                            'n2.sirtv.info',
                        ];

                        $cardLinksDebug = [];
                        $candidateValues = [];

                        // Some SirTV pages put the match URL on the card itself
                        // (data-href/data-url) instead of rendering an <a href>.
                        foreach (['data-href', 'data-url', 'href'] as $attribute) {
                            $value = trim($card->getAttribute($attribute));
                            if ($value !== '') {
                                $candidateValues[] = ['url' => $value, 'source' => 'card-' . $attribute];
                            }
                        }

                        foreach ($xpath->query(".//a[@href]", $card) as $candidateLink) {
                            $value = trim($candidateLink->getAttribute('href'));
                            if ($value !== '') {
                                $candidateValues[] = ['url' => $value, 'source' => 'anchor'];
                            }
                        }

                        // Older SirTV cards sometimes navigate through an onclick handler.
                        $onclick = trim($card->getAttribute('onclick'));
                        if ($onclick !== '' && preg_match_all("~['\"]([^'\"]+)['\"]~", $onclick, $onclickMatches)) {
                            foreach ($onclickMatches[1] as $value) {
                                if (preg_match('~^(?:https?:)?//|^/~i', $value)) {
                                    $candidateValues[] = ['url' => $value, 'source' => 'card-onclick'];
                                }
                            }
                        }

                        foreach ($candidateValues as $candidate) {
                            $candidateUrl = trim($candidate['url']);
                            $candidateSource = $candidate['source'];
                            $cardLinksDebug[] = $candidateSource . ':' . $candidateUrl;

                            if ($candidateUrl === '' || str_starts_with($candidateUrl, '#')) {
                                continue;
                            }

                            if (str_starts_with($candidateUrl, '//')) {
                                $candidateUrl = 'https:' . $candidateUrl;
                            } elseif (!preg_match('/^https?:\\/\\//i', $candidateUrl)) {
                                $baseScheme = parse_url($sourcePageUrl ?? '', PHP_URL_SCHEME) ?: 'https';
                                $baseHost = parse_url($sourcePageUrl ?? '', PHP_URL_HOST) ?: 'tvsiir.live';
                                $candidateUrl = $baseScheme . '://' . $baseHost . '/' . ltrim($candidateUrl, '/');
                            }

                            $candidateParts = parse_url($candidateUrl);
                            $candidateHost = strtolower($candidateParts['host'] ?? '');
                            $candidateScheme = strtolower($candidateParts['scheme'] ?? '');
                            $candidatePath = strtolower($candidateParts['path'] ?? '');
                            $candidateQuery = $candidateParts['query'] ?? '';

                            $candidateIsMatch =
                                preg_match('~/(?:matches?|game|fixture)(?:/|$)~', $candidatePath)
                                || preg_match('~[^/]+-vs-[^/]+~i', $candidatePath)
                                || preg_match('/(?:^|&)(?:m|match|fixture)=\\d+(?:&|$)/', $candidateQuery);

                            // Explicit card-level navigation is authoritative for this
                            // fixture even when SirTV uses an opaque slug without "-vs-".
                            if (
                                str_starts_with($candidateSource, 'card-')
                                && $candidatePath !== ''
                                && $candidatePath !== '/'
                            ) {
                                $candidateIsMatch = true;
                            }

                            if (
                                (
                                    in_array($candidateHost, $allowedHosts, true)
                                    || preg_match('/(^|\\.)sirtv\\.info$/i', $candidateHost)
                                )
                                && $candidateScheme === 'https'
                                && $candidateIsMatch
                            ) {
                                $link = $candidateSource === 'anchor'
                                    ? $candidateLink
                                    : true;
                                $sourceUrl = $candidateUrl;
                                break;
                            }
                        }

                        if ($sourceUrl && $link === true) {
                            // Card-level URLs are valid fixture links even without an anchor.
                            $link = $dom->createElement('a');
                            $link->setAttribute('href', $sourceUrl);
                            $link->setAttribute('title', '');
                        }

                        if (!$link || !$sourceUrl) {
                            // Keep the fixture even when SirTV exposes no individual match URL.
                            // The stream bot can resolve the URL later; cleanup is disabled
                            // because this source card was only partially verified.
                            $cleanupSafe = false;
                            $result['link_diagnostics'][] = [
                                'day' => $day,
                                'external_id' => $externalId,
                                'candidate_links' => $cardLinksDebug,
                                'card_data_href' => $card->getAttribute('data-href'),
                                'card_data_url' => $card->getAttribute('data-url'),
                                'card_onclick' => $card->getAttribute('onclick'),
                                'card_html' => substr($dom->saveHTML($card) ?: '', 0, 3500),
                            ];

                            Log::warning('Tvsiir match card has no valid link; importing without source URL', [
                                'day' => $day,
                                'external_id' => $externalId,
                                'candidate_links' => $cardLinksDebug,
                                'home' => $homeSourceName,
                                'away' => $awaySourceName,
                            ]);
                        }

                        if (!preg_match('/^m-\\d+$/', $externalId)) {
                            // URL identity when available; otherwise stable identity from
                            // kickoff and source team labels so the fixture is not skipped.
                            $identity = $sourceUrl
                                ? strtolower(rtrim($sourceUrl, '/'))
                                : implode('|', [
                                    $day,
                                    $startsAt->toIso8601String(),
                                    mb_strtolower(trim($homeSourceName)),
                                    mb_strtolower(trim($awaySourceName)),
                                ]);
                            $externalId = 'tvsiir-' . substr(hash('sha256', $identity), 0, 40);
                        }

                        $seenExternalIds[] = $externalId;

                        $host = strtolower(parse_url($sourceUrl ?? '', PHP_URL_HOST) ?? '');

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
                            $slugNames = $sourceUrl
                                ? $this->getEnglishTeamNames($sourceUrl, $homeSourceName, $awaySourceName)
                                : null;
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

                        $sourceTitle = $link ? $link->getAttribute('title') : '';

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

                        // Importing a SirTV fixture must not depend on API-Football
                        // availability or its daily request quota. Enrichment is optional.
                        $apiFixture = null;
                        try {
                            $apiFixture = $this->apiFootball->findFixtureForTeamsOnDate(
                                $fixtureDate,
                                $slugNames['home'],
                                $slugNames['away'],
                                $this->apiFootball->resolveCompetitionFromSourceName($competitionSourceName)['name']
                                    ?? $competitionName
                            );
                        } catch (Throwable $apiError) {
                            Log::warning('API-Football enrichment skipped; keeping SirTV fixture', [
                                'external_id' => $externalId,
                                'message' => $apiError->getMessage(),
                            ]);
                        }

                        $apiLeague = $apiFixture['league'] ?? [];
                        $apiFixtureId = (int) data_get($apiFixture, 'fixture.id', 0);

                        // Prefer official API-Football crests when the fixture's
                        // team order can be verified. Otherwise keep the SirTV URLs.
                        if ($apiFixtureId > 0) {
                            $apiHomeName = (string) data_get($apiFixture, 'teams.home.name', '');
                            $apiAwayName = (string) data_get($apiFixture, 'teams.away.name', '');
                            $apiHomeLogo = data_get($apiFixture, 'teams.home.logo');
                            $apiAwayLogo = data_get($apiFixture, 'teams.away.logo');

                            $sameOrder = $this->teamLogoNamesMatch($slugNames['home'], $apiHomeName)
                                && $this->teamLogoNamesMatch($slugNames['away'], $apiAwayName);
                            $reversedOrder = $this->teamLogoNamesMatch($slugNames['home'], $apiAwayName)
                                && $this->teamLogoNamesMatch($slugNames['away'], $apiHomeName);

                            if ($sameOrder) {
                                $homeLogo = $apiHomeLogo ?: $homeLogo;
                                $awayLogo = $apiAwayLogo ?: $awayLogo;
                            } elseif ($reversedOrder) {
                                $homeLogo = $apiAwayLogo ?: $homeLogo;
                                $awayLogo = $apiHomeLogo ?: $awayLogo;
                            }
                        }
                        $mappedCompetition = $this->apiFootball->resolveCompetitionFromSourceName(
                            $competitionSourceName
                        );

                        $apiCompetitionVerified = $apiFixtureId > 0
                            && !empty($apiLeague['name'])
                            && (
                                !$mappedCompetition
                                || $this->apiFootball->normalizeCompetitionIdentityForImport($apiLeague['name'])
                                    === $this->apiFootball->normalizeCompetitionIdentityForImport($mappedCompetition['name'])
                            );

                        $competitionName = trim((string) (
                            ($apiCompetitionVerified ? ($apiLeague['name'] ?? null) : null)
                            ?? $mappedCompetition['name']
                            ?? ($existing->competition_name ?? null)
                            ?? $competitionName
                            ?? $competitionSourceName
                            ?? ''
                        )) ?: null;

                        $competitionLogo = ($apiCompetitionVerified ? ($apiLeague['logo'] ?? null) : null)
                            ?: ($mappedCompetition['logo'] ?? null)
                            ?: ($existing->competition_logo ?? null);
                        $competitionCountry = ($apiCompetitionVerified ? ($apiLeague['country'] ?? null) : null)
                            ?: ($existing->country ?? null)
                            ?: ($mappedCompetition['country'] ?? null);
                        $competitionFlag = ($apiCompetitionVerified ? ($apiLeague['flag'] ?? null) : null)
                            ?: ($existing->country_flag ?? null)
                            ?: ($mappedCompetition['flag'] ?? null);

                        $leagueCountry = strtolower(trim((string) $competitionCountry));
                        $internationalCountries = [
                            '', 'world', 'international', 'europe', 'asia',
                            'africa', 'south america', 'north america', 'oceania',
                        ];
                        $competitionType = $mappedCompetition['competition_type']
                            ?? (in_array($leagueCountry, $internationalCountries, true)
                                ? 'international'
                                : 'domestic');

                        $apiCompetitionData = ($apiFixtureId > 0 || $mappedCompetition) ? [
                            'fixture_id' => $apiFixtureId > 0 ? $apiFixtureId : null,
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
                            ->orWhere('source_url', 'like', '%siiiir.kora-live.app/%')
                            ->orWhere('source_url', 'like', '%sirtv.info/%');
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

                            // Approval may have reused an API/manual fixture.
                            // Delete only a match carrying this exact TVSiir external ID.
                            if ($matchGame && $matchGame->external_id === $pending->external_id) {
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

        // Prefer lazy-loaded/original assets over a tiny placeholder in src.
        $candidates = [
            $node->getAttribute('data-src'),
            $node->getAttribute('data-lazy-src'),
            $node->getAttribute('data-original'),
            $node->getAttribute('src'),
        ];

        // If srcset exists, choose the largest declared image candidate.
        $srcset = trim($node->getAttribute('srcset'));
        if ($srcset !== '') {
            $bestUrl = null;
            $bestWidth = -1;

            foreach (explode(',', $srcset) as $entry) {
                $parts = preg_split('/\s+/', trim($entry));
                $candidateUrl = $parts[0] ?? '';
                $descriptor = $parts[1] ?? '';
                $width = preg_match('/^(\d+)w$/', $descriptor, $m)
                    ? (int) $m[1]
                    : (str_ends_with($descriptor, 'x') ? (float) rtrim($descriptor, 'x') : 0);

                if ($candidateUrl !== '' && $width >= $bestWidth) {
                    $bestWidth = $width;
                    $bestUrl = $candidateUrl;
                }
            }

            if ($bestUrl) {
                array_unshift($candidates, $bestUrl);
            }
        }

        foreach ($candidates as $url) {
            $url = trim((string) $url);
            if ($url === '' || str_starts_with($url, 'data:')) {
                continue;
            }

            if (str_starts_with($url, '//')) {
                $url = 'https:' . $url;
            } elseif (str_starts_with($url, '/')) {
                $url = 'https://tvsiiir.co' . $url;
            }

            if (filter_var($url, FILTER_VALIDATE_URL)) {
                return $url;
            }
        }

        return null;
    }

    private function teamLogoNamesMatch(string $sourceName, string $apiName): bool
    {
        $normalize = static function (string $name): string {
            $name = strtolower(preg_replace('/[^a-z0-9]+/i', '', $name) ?? '');

            $aliases = [
                'brightonandhovealbion' => 'brighton',
                'sunderlandafc' => 'sunderland',
                'evertonfc' => 'everton',
                'fulhamfc' => 'fulham',
                'ipswichtown' => 'ipswich',
                'ipswichtownfc' => 'ipswich',
            ];

            return $aliases[$name] ?? preg_replace('/(footballclub|fc|afc|cf)$/', '', $name);
        };

        $source = $normalize($sourceName);
        $api = $normalize($apiName);

        return $source !== '' && $api !== '' && $source === $api;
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
        // Keep the source name unchanged. The English competition name and
        // official logo are supplied automatically by API-Football when the
        // fixture is matched by its teams and date.
        $name = trim((string) $name);

        return $name !== '' ? $name : null;
    }
}
