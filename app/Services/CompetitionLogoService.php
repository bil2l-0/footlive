<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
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
     * Find an exact football competition entity and its official logo.
     * Both successful and unsuccessful lookups are cached for 30 days.
     */
    public function findOfficialLogo(?string $competitionName, ?array &$diagnostics = null): ?string
    {
        $competitionName = trim((string) $competitionName);

        if ($competitionName === '') {
            $diagnostics = [
                'source' => 'wikidata',
                'status' => 'missing_competition_name',
            ];
            return null;
        }

        $cacheKey = 'wikidata_competition_logo_v2_' . sha1($this->normalize($competitionName));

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
                    return ['logo' => null, 'diagnostics' => $details];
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
                    return ['logo' => null, 'diagnostics' => $details];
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
                    return ['logo' => null, 'diagnostics' => $details];
                }

                $claims = $entityResponse->json("entities.{$entityId}.claims", []);
                $logoFile = $claims['P154'][0]['mainsnak']['datavalue']['value'] ?? null;

                if (!is_string($logoFile) || trim($logoFile) === '') {
                    $details['status'] = 'official_logo_not_recorded';
                    return ['logo' => null, 'diagnostics' => $details];
                }

                $details['status'] = 'logo_found';

                return [
                    'logo' => 'https://commons.wikimedia.org/wiki/Special:FilePath/' . rawurlencode($logoFile),
                    'diagnostics' => $details,
                ];
            } catch (Throwable $e) {
                $details['status'] = 'exception';
                $details['error'] = $e->getMessage();

                return ['logo' => null, 'diagnostics' => $details];
            }
        });

        $diagnostics = $cached['diagnostics'] ?? [
            'source' => 'wikidata',
            'competition_name' => $competitionName,
            'status' => 'unexpected_cached_result',
        ];

        return $cached['logo'] ?? null;
    }
}
