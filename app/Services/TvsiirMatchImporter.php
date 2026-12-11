<?php

namespace App\Services;


use App\Models\PendingMatch;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Carbon;
use DOMDocument;
use DOMXPath;
use DOMNode;
use Throwable;

class TvsiirMatchImporter
{
    private array $competitionTranslations = [
        'الدوري المصري' => 'Egyptian Premier League',
        'الدوري الإنجليزي' => 'Premier League',
        'الدوري الإسباني' => 'La Liga',
        'الدوري الإيطالي' => 'Serie A',
        'الدوري الألماني' => 'Bundesliga',
        'الدوري الفرنسي' => 'Ligue 1',
        'الدوري الأوروبي' => 'UEFA Europa League',
        'دوري أبطال أوروبا' => 'UEFA Champions League',
        'دوري أبطال اوروبا' => 'UEFA Champions League',
        'دوري المؤتمر الأوروبي' => 'UEFA Conference League',
        'كأس العالم' => 'FIFA World Cup',
        'كأس أمم أفريقيا' => 'Africa Cup of Nations',

        // الدوري المغربي
        'الدوري المغربي' => 'Botola Pro',
        'البطولة الاحترافية المغربية' => 'Botola Pro',
        'البطولة الاحترافية' => 'Botola Pro',
    ];

    private array $knownTeamNames = [
        'بتروجت' => 'Petrojet',
        'بيراميدز' => 'Pyramids',
        'أولمبيك مارسيليا' => 'Olympique de Marseille',
        'سيلتا فيجو' => 'Celta Vigo',
        'ياغييلونيا بياويستوك' => 'Jagiellonia',
        'كريستال بالاس' => 'Crystal Palace',
        'هبوعيل بئر سبع' => 'Hapoel Beer Sheva',
        'يوفنتوس' => 'Juventus',
        'غزل المحلة' => 'Ghazl El Mehalla',
        'الأهلي' => 'Al Ahly SC',
        'باير ليفركوزن' => 'Bayer Leverkusen',
        'بشكتاش' => 'Besiktas',
        'ميلان' => 'AC Milan',
        'سندرلاند' => 'Sunderland',
        'طرابزون سبور' => 'Trabzonspor',
        'يابلونك' => 'Jablonec 97',
        'برايتون' => 'Brighton',
        'موناكو' => 'Monaco',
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
            'errors' => [],
        ];

        foreach ($pages as $day => $url) {
            try {
                $response = Http::timeout(30)
                    ->withHeaders([
                        'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120 Safari/537.36',
                        'Accept-Language' => 'ar,en;q=0.9',
                    ])
                    ->get($url);

                if (!$response->successful()) {
                    $result['errors'][] = "Could not fetch {$day} matches. HTTP {$response->status()}";
                    continue;
                }

                libxml_use_internal_errors(true);

                $dom = new DOMDocument('1.0', 'UTF-8');
                $dom->loadHTML('<?xml encoding="UTF-8">' . $response->body());

                $xpath = new DOMXPath($dom);

                $cards = $xpath->query(
                    "//div[contains(concat(' ', normalize-space(@class), ' '), ' AY_Match ')]"
                );

                foreach ($cards as $card) {
                    $result['found']++;

                    try {
                        $externalId = $card->getAttribute('id');

                        if (!preg_match('/^m-\d+$/', $externalId)) {
                            $result['skipped']++;
                            continue;
                        }

                        $classes = ' ' . $card->getAttribute('class') . ' ';

                        if (
                            str_contains($classes, ' finished ') ||
                            str_contains($classes, ' ended ')
                        ) {
                            $result['skipped']++;
                            continue;
                        }

                        $start = $card->getAttribute('data-start');

                        if (!$start) {
                            $result['skipped']++;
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
                            $result['skipped']++;
                            continue;
                        }

                        $link = $xpath->query(".//a[@href]", $card)->item(0);

                        if (!$link) {
                            $result['skipped']++;
                            continue;
                        }

                        $sourceUrl = $link->getAttribute('href');

                        if (!str_starts_with($sourceUrl, 'http')) {
                            $sourceUrl = 'https://tvsiir.co/' . ltrim($sourceUrl, '/');
                        }

                        $slugNames = $this->getEnglishTeamNames(
                            $sourceUrl,
                            $homeSourceName,
                            $awaySourceName
                        );

                        if (!$slugNames) {
                            $result['skipped']++;
                            continue;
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

                        $competitionSourceName = $this->getCompetitionSourceName($sourceTitle);

                        $competitionName = $this->translateCompetition(
                            $competitionSourceName
                        );

                        $existing = PendingMatch::where(
                            'external_id',
                            $externalId
                        )->first();

                        if ($existing && $existing->review_status !== 'pending') {
                            $existing->update([
                                'last_seen_at' => now(),
                            ]);

                            $result['skipped']++;
                            continue;
                        }

                        $data = [
                            'home_team_name' => $slugNames['home'],
                            'away_team_name' => $slugNames['away'],
                            'home_team_source_name' => $homeSourceName,
                            'away_team_source_name' => $awaySourceName,
                            'home_team_logo' => $homeLogo,
                            'away_team_logo' => $awayLogo,
                            'competition_name' => $competitionName,
                            'competition_source_name' => $competitionSourceName,
                            'starts_at' => $startsAt,
                            'source_url' => $sourceUrl,
                            'last_seen_at' => now(),
                            'raw_data' => [
                                'source' => 'tvsiir',
                                'day_page' => $day,
                                'source_title' => $sourceTitle,
                            ],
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
                        $result['skipped']++;
                        $result['errors'][] = $externalId . ': ' . $e->getMessage();
                    }
                }

                libxml_clear_errors();

            } catch (Throwable $e) {
                $result['errors'][] = $day . ': ' . $e->getMessage();
            }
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

        if (!preg_match(
            '/^(.+?)-vs-(.+?)(?:-في-|-\d{4}-\d{2}-\d{2}|$)/u',
            $slug,
            $matches
        )) {
            return null;
        }

        $home = $this->formatEnglishName($matches[1]);
        $away = $this->formatEnglishName($matches[2]);

        if (!$home || !$away) {
            return null;
        }

        // التحقق من أسماء الفرق العربية المعروفة
        $knownHome = $this->knownTeamNames[$homeSourceName] ?? null;
        $knownAway = $this->knownTeamNames[$awaySourceName] ?? null;

        if ($knownHome && $this->normalizeName($knownHome) !== $this->normalizeName($home)) {
            return null;
        }

        if ($knownAway && $this->normalizeName($knownAway) !== $this->normalizeName($away)) {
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
        return strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $name));
    }

    private function getCompetitionSourceName(?string $title): ?string
    {
        if (!$title) {
            return null;
        }

        if (preg_match('/في دوري\s+(.+)$/u', $title, $matches)) {
            return trim($matches[1]);
        }

        return null;
    }

    private function translateCompetition(?string $name): ?string
    {
        if (!$name) {
            return null;
        }

        return $this->competitionTranslations[$name] ?? null;
    }
}
