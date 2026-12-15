<?php

namespace App\\Services;

use Illuminate\\Support\\Facades\\Cache;
use Illuminate\\Support\\Facades\\Http;
use Illuminate\\Support\\Str;
use Throwable;

class CompetitionLogoService
{
    private function normalize(string $value): string
    {
        return Str::of($value)
            ->lower()
            ->ascii()
            ->replaceMatches('/[^a-z0-9]+/', '')
            ->toString();
    }

    /**
     * Search Wikidata for an exact competition label and return its official logo.
     * Results (including misses) are cached to avoid repeated external requests.
     */
    public function findOfficialLogo(?string $competitionName, ?array &$diagnostics = null): ?string
    {
        $diagnostics = [
            'source' => 'wikidata',
            'competition_name' => $competitionName,
            'status' => 'not_searched',
            'entity_id' => null,
        ];

        $competitionName = trim((string) $competitionName);

        if ($competitionName === '') {
            $details['status'] = 'missing_competition_name';
            return ['logo' => null, 'diagnostics' => $details];
        }

        $cacheKey = 'wikidata_competition_logo_v1_' . sha1($this->normalize($competitionName));

        $cached = Cache::remember($cacheKey, now()->addDays(30), function () use ($competitionName) {
            $details = [
                'source' => 'wikidata',
                'competition_name' => $competitionName,
                'status' => 'not_found',
                'entity_id' => null,
            ];
            try {
                $search = Http::timeout(12)
                    ->retry(1, 500)
                    ->withHeaders([
                        'Accept' => 'application/json',
                        'User-Agent' => 'FootLive/1.0 (competition logo lookup)',
                    ])
                    ->get('https://www.wikidata.org/w/api.php', [
                        'action' => 'wbsearchentities',
                        'search' => $competitionName,
                        'language' => 'en',
                        'uselang' => 'en',
                        'type' => 'item',
                        'limit' => 8,
                        'format' => 'json',
                    ]);

                if (!$search->successful()) {
                    $details['status'] = 'search_http_' . $search->status();
                    return null;
                }

                $results = $search->json('search', []);
                $wanted = $this->normalize($competitionName);
                $candidate = null;

                foreach ($results as $item) {
                    $label = (string) ($item['label'] ?? '');
                    $description = Str::lower((string) ($item['description'] ?? ''));

                    if ($this->normalize($label) !== $wanted) {
                        continue;
                    }

                    if (!preg_match('/football|soccer|association football|football league|football cup/i', $description)) {
                        continue;
                    }

                    $candidate = $item;
                    break;
                }

                if (!$candidate || empty($candidate['id'])) {
                    $details['status'] = 'exact_football_competition_not_found';
                    return null;
                }

                $entityId = $candidate['id'];
                $details['entity_id'] = $entityId;

                $entityResponse = Http::timeout(12)
                    ->retry(1, 500)
                    ->withHeaders([
                        'Accept' => 'application/json',
                        'User-Agent' => 'FootLive/1.0 (competition logo lookup)',
                    ])
                    ->get('https://www.wikidata.org/w/api.php', [
                        'action' => 'wbgetentities',
                        'ids' => $entityId,
                        'props' => 'claims',
                        'format' => 'json',
                    ]);

                if (!$entityResponse->successful()) {
                    $details['status'] = 'entity_http_' . $entityResponse->status();
                    return null;
                }

                $claims = $entityResponse->json("entities.{$entityId}.claims", []);
                $logoFile = $claims['P154'][0]['mainsnak']['datavalue']['value'] ?? null;

                if (!is_string($logoFile) || trim($logoFile) === '') {
                    $details['status'] = 'official_logo_not_recorded';
                    return null;
                }

                $details['status'] = 'logo_found';

                return ['logo' => 'https://commons.wikimedia.org/wiki/Special:FilePath/' . rawurlencode($logoFile), 'diagnostics' => $details];
            } catch (Throwable $e) {
                $details['status'] = 'exception';
                $details['error'] = $e->getMessage();
                return null;
            }
        });

        $diagnostics = $cached['diagnostics'] ?? [
            'source' => 'wikidata',
            'competition_name' => $competitionName,
            'status' => 'unexpected_cached_result',
            'entity_id' => null,
        ];

        return $cached['logo'] ?? null;
    }
}
