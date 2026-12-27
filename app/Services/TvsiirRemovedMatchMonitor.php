<?php

namespace App\Services;

use App\Models\MatchGame;
use App\Models\PendingMatch;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use DOMDocument;
use DOMXPath;
use Throwable;

class TvsiirRemovedMatchMonitor
{
    private const PAGES = [
        'today' => 'https://tvsiiir.co/today-matches/',
        'tomorrow' => 'https://tvsiiir.co/tomorrow-matches/',
    ];

    /**
     * Convert a source card identifier into the exact external_id format
     * used by PendingMatch. The source may expose it on the card or in a
     * nested match link, depending on the page template.
     */
    private function extractExternalId(\DOMElement $card, DOMXPath $xpath): ?string
    {
        // The SirTV card's own m-<id> is authoritative. Nested anchors may
        // contain unrelated IDs (team/player links), so do not let them
        // create a false conflict with the fixture identifier.
        $cardId = trim($card->getAttribute('id'));
        if (preg_match('/^m-(\\d+)$/i', $cardId, $matches)) {
            return 'm-' . $matches[1];
        }

        $candidates = [];

        $add = static function ($value) use (&$candidates): void {
            $value = trim((string) $value);
            if ($value === '') {
                return;
            }

            if (preg_match('/^m-(\d+)$/i', $value, $matches)) {
                $candidates[] = 'm-' . $matches[1];
            } elseif (preg_match('/^\d+$/', $value)) {
                $candidates[] = 'm-' . $value;
            }
        };

        $add($card->getAttribute('id'));
        foreach (['data-id', 'data-match-id', 'data-fixture-id', 'data-match'] as $attribute) {
            $add($card->getAttribute($attribute));
        }

        $links = $xpath->query('.//a[@href]', $card);
        if ($links) {
            foreach ($links as $link) {
                $href = html_entity_decode($link->getAttribute('href'), ENT_QUOTES | ENT_HTML5);
                $query = parse_url($href, PHP_URL_QUERY) ?: '';
                parse_str($query, $params);

                foreach (['m', 'match', 'match_id', 'fixture_id', 'id'] as $key) {
                    if (isset($params[$key]) && is_scalar($params[$key])) {
                        $add($params[$key]);
                    }
                }

                if (preg_match('/(?:^|[?&])(?:m|match|match_id|fixture_id|id)=(\d+)/i', $href, $matches)) {
                    $add($matches[1]);
                }
            }
        }

        $candidates = array_values(array_unique($candidates));

        // Conflicting IDs indicate a changed or ambiguous source template.
        // In that case the caller cancels deletion rather than guessing.
        return count($candidates) === 1 ? $candidates[0] : null;
    }

    public function monitor(): array
    {
        $seenIds = [];
        $pageCounts = [];

        // Verify both source pages completely before deleting anything.
        foreach (self::PAGES as $day => $url) {
            try {
                $response = Http::retry(3, 1200)
                    ->timeout(35)
                    ->withHeaders([
                        'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/131 Safari/537.36',
                        'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                        'Accept-Language' => 'ar,en;q=0.9',
                    ])
                    ->get($url);

                if (!$response->successful()) {
                    throw new RuntimeException("{$day} page returned HTTP {$response->status()}.");
                }

                libxml_use_internal_errors(true);
                $dom = new DOMDocument('1.0', 'UTF-8');
                if (!$dom->loadHTML('<?xml encoding="UTF-8">' . $response->body())) {
                    throw new RuntimeException("Could not parse {$day} page.");
                }

                $xpath = new DOMXPath($dom);
                $cards = $xpath->query(
                    "//div[contains(concat(' ', normalize-space(@class), ' '), ' AY_Match ')]"
                );

                if (!$cards || $cards->length === 0) {
                    throw new RuntimeException("No match cards found on {$day} page; deletion cancelled.");
                }

                $pageCounts[$day] = $cards->length;

                foreach ($cards as $card) {
                    if (!$card instanceof \DOMElement) {
                        throw new RuntimeException("Unexpected match card structure on {$day} page; deletion cancelled.");
                    }

                    $externalId = $this->extractExternalId($card, $xpath);
                    if (!$externalId) {
                        $rawId = trim($card->getAttribute('id'));
                        throw new RuntimeException(
                            "Could not safely identify a match card on {$day} page (id='{$rawId}'); deletion cancelled."
                        );
                    }

                    $seenIds[$externalId] = true;
                }

                libxml_clear_errors();
            } catch (Throwable $e) {
                libxml_clear_errors();
                Log::warning('TVSiir removal monitor verification failed', [
                    'page' => $day,
                    'error' => $e->getMessage(),
                ]);

                return [
                    'status' => 'verification_failed',
                    'deleted' => 0,
                    'page_counts' => $pageCounts,
                    'message' => $e->getMessage(),
                ];
            }
        }

        $seenIds = array_keys($seenIds);
        $todayStart = Carbon::now('Africa/Casablanca')->startOfDay()->utc();
        $tomorrowEnd = Carbon::now('Africa/Casablanca')->addDay()->endOfDay()->utc();
        $deletedPending = 0;
        $deletedSiteMatches = 0;
        $deletedExternalIds = [];

        // Reconcile the complete today/tomorrow schedule, including fixtures
        // whose kickoff has already passed or that already have a stream URL.
        // SirTV is the source of truth for these source-owned m-<id> fixtures.
        DB::transaction(function () use (
            $seenIds,
            $todayStart,
            $tomorrowEnd,
            &$deletedPending,
            &$deletedSiteMatches,
            &$deletedExternalIds
        ) {
            $missingPending = PendingMatch::query()
                ->where(function ($query) {
                    $query->where('source_url', 'like', '%tvsiir.co/%')
                        ->orWhere('source_url', 'like', '%tvsiiir.co/%')
                        ->orWhere('source_url', 'like', '%siiiir.kora-live.app/%');
                })
                ->whereBetween('starts_at', [$todayStart, $tomorrowEnd])
                ->whereNotIn('external_id', $seenIds)
                ->lockForUpdate()
                ->get();

            foreach ($missingPending as $pending) {
                $externalId = (string) $pending->external_id;
                if (preg_match('/^m-[0-9]+$/i', $externalId)) {
                    $deletedExternalIds[$externalId] = true;
                }
                $pending->delete();
                $deletedPending++;
            }

            // Delete from the actual FootLive match table, not only Pending Matches.
            // Include live/started fixtures and records that already have stream_url.
            $missingSiteMatches = MatchGame::query()
                ->where('external_id', 'like', 'm-%')
                ->whereBetween('starts_at', [$todayStart, $tomorrowEnd])
                ->whereNotIn('external_id', $seenIds)
                ->lockForUpdate()
                ->get();

            foreach ($missingSiteMatches as $match) {
                $externalId = (string) $match->external_id;
                if (!preg_match('/^m-[0-9]+$/i', $externalId)) {
                    continue;
                }

                $deletedExternalIds[$externalId] = true;
                $matchId = $match->id;
                $match->delete();
                $deletedSiteMatches++;

                Log::info('TVSiir removed match deleted from FootLive match table', [
                    'external_id' => $externalId,
                    'match_game_id' => $matchId,
                ]);
            }
        });

        return [
            'status' => 'success',
            'deleted_pending_matches' => $deletedPending,
            'deleted_footlive_matches' => $deletedSiteMatches,
            'deleted_external_ids' => array_values(array_keys($deletedExternalIds)),
            'source_match_cards' => array_sum($pageCounts),
            'page_counts' => $pageCounts,
            'checked_at' => now('UTC')->toIso8601String(),
        ];
    }
}
