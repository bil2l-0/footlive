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
        'Ã˜Â§Ã™â€žÃ˜Â¯Ã™Ë†Ã˜Â±Ã™Å  Ã˜Â§Ã™â€žÃ™â€¦Ã˜ÂµÃ˜Â±Ã™Å ' => 'Egyptian Premier League',
        'Ã˜Â§Ã™â€žÃ˜Â¯Ã™Ë†Ã˜Â±Ã™Å  Ã˜Â§Ã™â€žÃ˜Â¥Ã™â€ Ã˜Â¬Ã™â€žÃ™Å Ã˜Â²Ã™Å ' => 'Premier League',
        'Ã˜Â§Ã™â€žÃ˜Â¯Ã™Ë†Ã˜Â±Ã™Å  Ã˜Â§Ã™â€žÃ˜Â¥Ã˜Â³Ã˜Â¨Ã˜Â§Ã™â€ Ã™Å ' => 'La Liga',
        'Ã˜Â§Ã™â€žÃ˜Â¯Ã™Ë†Ã˜Â±Ã™Å  Ã˜Â§Ã™â€žÃ˜Â¥Ã™Å Ã˜Â·Ã˜Â§Ã™â€žÃ™Å ' => 'Serie A',
        'Ã˜Â§Ã™â€žÃ˜Â¯Ã™Ë†Ã˜Â±Ã™Å  Ã˜Â§Ã™â€žÃ˜Â£Ã™â€žÃ™â€¦Ã˜Â§Ã™â€ Ã™Å ' => 'Bundesliga',
        'Ã˜Â§Ã™â€žÃ˜Â¯Ã™Ë†Ã˜Â±Ã™Å  Ã˜Â§Ã™â€žÃ™ÂÃ˜Â±Ã™â€ Ã˜Â³Ã™Å ' => 'Ligue 1',
        'Ã˜Â§Ã™â€žÃ˜Â¯Ã™Ë†Ã˜Â±Ã™Å  Ã˜Â§Ã™â€žÃ˜Â£Ã™Ë†Ã˜Â±Ã™Ë†Ã˜Â¨Ã™Å ' => 'UEFA Europa League',
        'Ã˜Â¯Ã™Ë†Ã˜Â±Ã™Å  Ã˜Â£Ã˜Â¨Ã˜Â·Ã˜Â§Ã™â€ž Ã˜Â£Ã™Ë†Ã˜Â±Ã™Ë†Ã˜Â¨Ã˜Â§' => 'UEFA Champions League',
        'Ã˜Â¯Ã™Ë†Ã˜Â±Ã™Å  Ã˜Â£Ã˜Â¨Ã˜Â·Ã˜Â§Ã™â€ž Ã˜Â§Ã™Ë†Ã˜Â±Ã™Ë†Ã˜Â¨Ã˜Â§' => 'UEFA Champions League',
        'Ã˜Â¯Ã™Ë†Ã˜Â±Ã™Å  Ã˜Â§Ã™â€žÃ™â€¦Ã˜Â¤Ã˜ÂªÃ™â€¦Ã˜Â± Ã˜Â§Ã™â€žÃ˜Â£Ã™Ë†Ã˜Â±Ã™Ë†Ã˜Â¨Ã™Å ' => 'UEFA Conference League',
        'Ã™Æ’Ã˜Â£Ã˜Â³ Ã˜Â§Ã™â€žÃ˜Â¹Ã˜Â§Ã™â€žÃ™â€¦' => 'FIFA World Cup',
        'Ã™Æ’Ã˜Â£Ã˜Â³ Ã˜Â£Ã™â€¦Ã™â€¦ Ã˜Â£Ã™ÂÃ˜Â±Ã™Å Ã™â€šÃ™Å Ã˜Â§' => 'Africa Cup of Nations',

        // Moroccan competitions
        'Ã˜Â§Ã™â€žÃ˜Â¯Ã™Ë†Ã˜Â±Ã™Å  Ã˜Â§Ã™â€žÃ™â€¦Ã˜ÂºÃ˜Â±Ã˜Â¨Ã™Å ' => 'Botola Pro',
        'Ã˜Â§Ã™â€žÃ˜Â¨Ã˜Â·Ã™Ë†Ã™â€žÃ˜Â© Ã˜Â§Ã™â€žÃ˜Â§Ã˜Â­Ã˜ÂªÃ˜Â±Ã˜Â§Ã™ÂÃ™Å Ã˜Â© Ã˜Â§Ã™â€žÃ™â€¦Ã˜ÂºÃ˜Â±Ã˜Â¨Ã™Å Ã˜Â©' => 'Botola Pro',
        'Ã˜Â§Ã™â€žÃ˜Â¨Ã˜Â·Ã™Ë†Ã™â€žÃ˜Â© Ã˜Â§Ã™â€žÃ˜Â§Ã˜Â­Ã˜ÂªÃ˜Â±Ã˜Â§Ã™ÂÃ™Å Ã˜Â©' => 'Botola Pro',
    ];

    private array $knownTeamNames = [
        'Ã˜Â¨Ã˜ÂªÃ˜Â±Ã™Ë†Ã˜Â¬Ã˜Âª' => 'Petrojet',
        'Ã˜Â¨Ã™Å Ã˜Â±Ã˜Â§Ã™â€¦Ã™Å Ã˜Â¯Ã˜Â²' => 'Pyramids',
        'Ã˜Â£Ã™Ë†Ã™â€žÃ™â€¦Ã˜Â¨Ã™Å Ã™Æ’ Ã™â€¦Ã˜Â§Ã˜Â±Ã˜Â³Ã™Å Ã™â€žÃ™Å Ã˜Â§' => 'Olympique de Marseille',
        'Ã˜Â³Ã™Å Ã™â€žÃ˜ÂªÃ˜Â§ Ã™ÂÃ™Å Ã˜Â¬Ã™Ë†' => 'Celta Vigo',
        'Ã™Å Ã˜Â§Ã˜ÂºÃ™Å Ã™Å Ã™â€žÃ™Ë†Ã™â€ Ã™Å Ã˜Â§ Ã˜Â¨Ã™Å Ã˜Â§Ã™Ë†Ã™Å Ã˜Â³Ã˜ÂªÃ™Ë’' => 'Jagiellonia',
        'Ã™Æ’Ã˜Â±Ã™Å Ã˜Â³Ã˜ÂªÃ˜Â§Ã™â€ž Ã˜Â¨Ã˜Â§Ã™â€žÃ˜Â§Ã˜Â³' => 'Crystal Palace',
        'Ã™â€¡Ã˜Â¨Ã™Ë†Ã˜Â¹Ã™Å Ã™â€ž Ã˜Â¨Ã˜Â¦Ã˜Â± Ã˜Â³Ã˜Â¨Ã˜Â¹' => 'Hapoel Beer Sheva',
        'Ã™Å Ã™Ë†Ã™ÂÃ™â€ Ã˜ÂªÃ™Ë†Ã˜Â³' => 'Juventus',
        'Ã˜ÂºÃ˜Â²Ã™â€ž Ã˜Â§Ã™â€žÃ™â€¦Ã˜Â­Ã™â€žÃ˜Â©' => 'Ghazl El Mehalla',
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
                $dom->loadHTML(
                    '<?xml encoding="UTF-8">' . $response->body()
                );

                $xpath = new DOMXPath($dom);

                $cards = $xpath->query(
                    "//div[contains(concat(' ', normalize-space(@class), ' '), ' AY_Match ')]"
                );

                foreach ($cards as $card) {
                    $result['found']++;

                    $externalId = $card->getAttribute('id');

                    try {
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

                        $sourceUrl = trim($link->getAttribute('href'));

                        if (!$sourceUrl) {
                            $result['skipped']++;
                            continue;
                        }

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

                            \Illuminate\Support\Facades\Log::warning(
                                'Tvsiir match skipped: could not extract team names',
                                [
                                    'external_id' => $externalId,
                                    'source_url' => $sourceUrl,
                                    'home_source_name' => $homeSourceName,
                                    'away_source_name' => $awaySourceName,
                                ]
                            );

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

                        $competitionSourceName = $this->getCompetitionSourceName(
                            $sourceTitle
                        );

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

                        \Illuminate\Support\Facades\Log::error(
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

        // رابط المباراة خاصو يحتوي على -vs-
        $parts = explode('-vs-', $slug, 2);

        if (count($parts) !== 2) {
            return null;
        }

        $homeSlug = $parts[0];
        $awaySlug = $parts[1];

        // حذف التاريخ من نهاية اسم الفريق الثاني.
        $awaySlug = preg_replace(
            '/-\d{4}-\d{2}-\d{2}.*$/u',
            '',
            $awaySlug
        ) ?? $awaySlug;

        // حذف لاحقة "في" العربية أو النص المشوه القديم.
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

        // التحقق من أسماء الفرق العربية المعروفة.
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

    private function getCompetitionSourceName(?string $title): ?string
    {
        if (!$title) {
            return null;
        }

        if (preg_match('/Ã™ÂÃ™Å  Ã˜Â¯Ã™Ë†Ã˜Â±Ã™Å \s+(.+)$/u', $title, $matches)) {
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
