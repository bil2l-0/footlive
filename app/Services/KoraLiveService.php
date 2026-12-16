<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Log;
use Throwable;

class KoraLiveService
{
    private string $baseUrl = 'https://koralive.com';

    public function fetchMatchLinks(): array
    {
        $response = Http::withHeaders([
            'User-Agent' => 'Mozilla/5.0 (compatible; FootLiveBot/1.0)',
            'Accept-Language' => 'en-US,en;q=0.9',
        ])->timeout(25)->get($this->baseUrl . '/en');

        if (!$response->successful()) {
            throw new \RuntimeException('KoraLive homepage HTTP ' . $response->status());
        }

        $html = $response->body();
        // Preserve HTML block boundaries for reliable text extraction.
        $html = preg_replace('~<br[^>]*>~i', "\n", $html) ?? $html;
        $html = preg_replace('~</(p|div|li|h[1-6]|section|article|tr)>~i', "\n", $html) ?? $html;
        $dom = new \DOMDocument();

        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">' . $html);
        libxml_clear_errors();

        $xpath = new \DOMXPath($dom);
        $links = [];

        foreach ($xpath->query('//a[@href]') as $anchor) {
            $href = (string) $anchor->getAttribute('href');

            if (!preg_match('~(?:https?://koralive\\.com)?/en/match/(\\d+)~i', $href, $match)) {
                continue;
            }

            $id = $match[1];
            $text = trim(preg_replace('/\\s+/u', ' ', $anchor->textContent) ?? '');

            $context = $anchor->parentNode?->textContent ?? $text;
            $context = trim(preg_replace('/\\s+/u', ' ', $context) ?? $text);

            $links[$id] = [
                'id' => $id,
                'url' => $this->baseUrl . '/en/match/' . $id,
                'text' => $text,
                'context' => $context,
            ];
        }

        return array_values($links);
    }

    public function fetchMatch(string $id, string $url): ?array
    {
        try {
            $response = Http::withHeaders([
                'User-Agent' => 'Mozilla/5.0 (compatible; FootLiveBot/1.0)',
                'Accept-Language' => 'en-US,en;q=0.9',
            ])->timeout(25)->get($url);

            if (!$response->successful()) {
                Log::warning('KoraLive match page failed', [
                    'id' => $id,
                    'http_status' => $response->status(),
                ]);
                return null;
            }

            $html = $response->body();
            // Keep block boundaries so labels, events and statistic snapshots remain parseable.
            $html = preg_replace('~<br[^>]*>~i', "\n", $html) ?? $html;
            $html = preg_replace('~</(p|div|li|h[1-6]|section|article|tr)>~i', "\n", $html) ?? $html;
            $dom = new \DOMDocument();

            libxml_use_internal_errors(true);
            $dom->loadHTML('<?xml encoding="UTF-8">' . $html);
            libxml_clear_errors();

            $text = $dom->textContent ?? '';
            $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $text = preg_replace('/[\\t ]+/u', ' ', $text) ?? $text;
            $text = preg_replace('/\\r\\n|\\r/u', "\n", $text) ?? $text;
            $text = preg_replace('/\\n{2,}/u', "\n", $text) ?? $text;
            $text = trim($text);

            $lineups = $this->extractSection($text, 'Expected lineups', ['Match statistics', 'Statistics', 'Live text', 'Match insights']);
            if (empty($lineups)) {
                $lineups = $this->extractSection($text, 'Lineups', ['Statistics', 'Live text', 'Match insights']);
            }

            $data = [
                'source' => 'koralive',
                'source_url' => $url,
                'source_match_id' => $id,
                'raw_text' => Str::limit($text, 30000, ''),
                'channels' => $this->extractSection($text, 'TV channels', ['live text', 'match insights']),
                'events' => $this->extractEvents($text),
                'lineups' => $lineups,
                'statistics_text' => $this->extractSection($text, 'Statistics', ['Lineups', 'Expected lineups', 'Live text', 'Match insights']),
                'statistics' => $this->extractStatistics($text),
                'insights' => $this->extractSection($text, 'Match insights', ['last updated']),
                'updated_at' => now()->toIso8601String(),
            ];

            $data['status'] = $this->extractStatus($text);
            $data['score'] = $this->extractScore($text);
            $data['stadium'] = $this->extractLabel($text, 'Stadium');
            $data['referee'] = $this->extractLabel($text, 'Referee');
            $data['minute'] = $this->extractMinute($text);

            return $data;
        } catch (Throwable $e) {
            Log::warning('KoraLive match scrape exception', [
                'id' => $id,
                'message' => $e->getMessage(),
            ]);
            return null;
        }
    }

    public function normalizeTeamName(?string $name): string
    {
        $name = Str::ascii((string) $name);
        $name = Str::lower($name);
        $name = preg_replace('/\\b(football club|soccer club|fc|cf|sc|afc|cfc|sfc)\\b/i', ' ', $name) ?? '';
        $name = preg_replace('/[^a-z0-9]/', '', $name) ?? '';

        $aliases = [
            'psg' => 'parissaintgermain',
            'paris' => 'parissaintgermain',
            'mancity' => 'manchestercity',
            'manutd' => 'manchesterunited',
            'manunited' => 'manchesterunited',
            'intermilan' => 'inter',
            'internazionale' => 'inter',
            'atleticodemadrid' => 'atleticomadrid',
            'atletico' => 'atleticomadrid',
            'bayernmunchen' => 'bayernmunich',
        ];

        return $aliases[$name] ?? $name;
    }

    public function linkMatches(array $links, string $home, string $away): ?array
    {
        $wantedHome = $this->normalizeTeamName($home);
        $wantedAway = $this->normalizeTeamName($away);

        if ($wantedHome === '' || $wantedAway === '') {
            return null;
        }

        foreach ($links as $link) {
            $haystack = $this->normalizeTeamName(
                ($link['text'] ?? '') . ' ' . ($link['context'] ?? '')
            );

            if (
                str_contains($haystack, $wantedHome) &&
                str_contains($haystack, $wantedAway)
            ) {
                return $link;
            }
        }

        return null;
    }

    private function extractLabel(string $text, string $label): ?string
    {
        if (preg_match('/\\b' . preg_quote($label, '/') . '\\s*:?\\s*([^\\n]{1,160})/iu', $text, $m)) {
            $value = trim($m[1]);
            $value = preg_replace('/\\s+(Status|Stadium|Referee|Score|Teams)\\s*:?.*$/iu', '', $value) ?? $value;
            return $value !== '' ? Str::limit($value, 160, '') : null;
        }
        return null;
    }

    private function extractStatus(string $text): ?string
    {
        if (preg_match('/\\bStatus\\s*:?\\s*(Live|Ended|Finished|Not started|Postponed|Cancelled|Suspended)/iu', $text, $m)) {
            return match (Str::lower($m[1])) {
                'live' => 'live',
                'ended', 'finished' => 'finished',
                'not started' => 'scheduled',
                default => Str::lower($m[1]),
            };
        }

        if (preg_match('/\\b(Full Time|Match Finished)\\b/iu', $text)) {
            return 'finished';
        }

        return null;
    }

    private function extractScore(string $text): ?array
    {
        if (preg_match('/\\bScore\\s*:?\\s*([^\\n]{3,120})/iu', $text, $m)) {
            $line = trim($m[1]);
            if (preg_match('/(\\d{1,2})\\s*[-:]\\s*(\\d{1,2})/', $line, $score)) {
                return ['home' => (int) $score[1], 'away' => (int) $score[2]];
            }
        }

        return null;
    }

    private function extractMinute(string $text): ?int
    {
        if (preg_match('/\\b(\\d{1,3})\\s*(?:\\x{27}|\\x{2032}|\\x{2019})/u', $text, $m)) {
            return (int) $m[1];
        }
        return null;
    }

    private function extractEvents(string $text): array
    {
        $events = [];
        if (preg_match('/live text(.*?)(?:match insights|last updated)/isu', $text, $m)) {
            foreach (preg_split('/\\n+/', trim($m[1])) as $line) {
                $line = trim($line);
                if ($line !== '' && preg_match('/\\d{1,3}\\s*(?:\\x{27}|\\x{2032}|\\x{2019})/u', $line)) {
                    $events[] = Str::limit($line, 500, '');
                }
            }
        }
        return array_values(array_unique($events));
    }

    private function extractStatistics(string $text): array
    {
        $statistics = [];
        $patterns = [
            'possession' => '/possession\\s+(\\d+%)\\s*[-–]\\s*(\\d+%)/iu',
            'shots' => '/shots\\s+(\\d+)\\s*[-–]\\s*(\\d+)/iu',
            'shots_on_target' => '/on target\\s+(\\d+)\\s*[-–]\\s*(\\d+)/iu',
            'corners' => '/corners\\s+(\\d+)\\s*[-–]\\s*(\\d+)/iu',
        ];

        foreach ($patterns as $key => $pattern) {
            if (preg_match_all($pattern, $text, $matches, PREG_SET_ORDER)) {
                $last = end($matches);
                $statistics[$key] = [
                    'home' => $last[1],
                    'away' => $last[2],
                ];
            }
        }

        return $statistics;
    }

    private function extractSection(string $text, string $start, array $ends): array
    {
        $endPattern = implode('|', array_map(fn ($v) => preg_quote($v, '/'), $ends));
        $pattern = '/'.preg_quote($start, '/').'(.*?)(?:'.$endPattern.'|$)/isu';

        if (!preg_match($pattern, $text, $m)) {
            return [];
        }

        $lines = preg_split('/\\n+/', trim($m[1])) ?: [];
        return array_values(array_filter(array_map(
            fn ($line) => Str::limit(trim($line), 300, ''),
            $lines
        )));
    }
}
