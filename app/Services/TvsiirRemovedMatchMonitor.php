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
        'today' => 'https://tvsiir.co/today-matches/',
        'tomorrow' => 'https://tvsiir.co/tomorrow-matches/',
    ];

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
                        'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120 Safari/537.36',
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
                $cards = $xpath->query("//div[contains(concat(' ', normalize-space(@class), ' '), ' AY_Match ')]");

                if (!$cards || $cards->length === 0) {
                    throw new RuntimeException("No match cards found on {$day} page; deletion cancelled.");
                }

                $pageCounts[$day] = $cards->length;
                foreach ($cards as $card) {
                    $id = trim($card->getAttribute('id'));
                    if (!preg_match('/^m-\d+$/', $id)) {
                        throw new RuntimeException("Invalid match card ID on {$day} page; deletion cancelled.");
                    }
                    $seenIds[$id] = true;
                }

                libxml_clear_errors();
            } catch (Throwable $e) {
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

        DB::transaction(function () use (
            $seenIds,
            $todayStart,
            $tomorrowEnd,
            &$deletedPending,
            &$deletedSiteMatches
        ) {
            $missing = PendingMatch::query()
                ->where(function ($query) {
                    $query->where('source_url', 'like', '%tvsiir.co/%')
                        ->orWhere('source_url', 'like', '%tvsiiir.co/%')
                        ->orWhere('source_url', 'like', '%siiiir.kora-live.app/%');
                })
                ->whereBetween('starts_at', [$todayStart, $tomorrowEnd])
                ->where('starts_at', '>', now('UTC'))
                ->whereNotIn('external_id', $seenIds)
                ->lockForUpdate()
                ->get();

            foreach ($missing as $pending) {
                // Delete only a fixture explicitly owned by this exact TVSiir ID.
                if ($pending->match_game_id) {
                    $match = MatchGame::query()
                        ->whereKey($pending->match_game_id)
                        ->lockForUpdate()
                        ->first();

                    if ($match && $match->external_id === $pending->external_id) {
                        $match->delete();
                        $deletedSiteMatches++;
                    }
                }

                $externalId = $pending->external_id;
                $matchGameId = $pending->match_game_id;
                $pending->delete();
                $deletedPending++;

                Log::info('TVSiir removed upcoming match deleted from FootLive', [
                    'external_id' => $externalId,
                    'match_game_id' => $matchGameId,
                ]);
            }
        });

        return [
            'status' => 'success',
            'deleted_pending_matches' => $deletedPending,
            'deleted_footlive_matches' => $deletedSiteMatches,
            'source_match_cards' => array_sum($pageCounts),
            'page_counts' => $pageCounts,
            'checked_at' => now('UTC')->toIso8601String(),
        ];
    }
}
