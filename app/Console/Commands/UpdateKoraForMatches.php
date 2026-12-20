<?php

namespace App\Console\Commands;

use App\Models\MatchGame;
use App\Services\KoraForService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class UpdateKoraForMatches extends Command
{
    protected $signature = 'footlive:update-korafor {--backfill : Include previously finished matches that have not been imported yet}';
    protected $description = 'Refresh KoraFor data for live matches linked through SirTV player URLs';

    public function handle(KoraForService $koraFor): int
    {
        $query = MatchGame::query()
            ->whereNotNull('starts_at')
            ->where('starts_at', '<=', now());

        if ($this->option('backfill')) {
            // One-time recovery: include old finished and live matches only when
            // KoraFor has not successfully populated them yet. A stream URL may
            // already contain the KoraFor game ID even when the linker missed it.
            $query->whereIn('status', ['live', 'finished'])
                ->where(function ($matches) {
                    $matches->whereNotNull('korafor_match_id')
                        ->orWhereNotNull('stream_url');
                })
                ->where(function ($matches) {
                    $matches->whereNull('korafor_updated_at')
                        ->orWhereNull('korafor_data');
                });
        } else {
            // Normal recurring mode remains limited to active/uncompleted matches.
            $query->where('status', '!=', 'finished')
                ->where(function ($matches) {
                    $matches->where('status', 'live')
                        ->orWhereNotNull('korafor_match_id');
                });
        }

        $matches = $query->orderBy('starts_at')->get();

        $updated = 0;
        $failed = 0;
        foreach ($matches as $match) {
            $gameId = $match->korafor_match_id
                ? (int) $match->korafor_match_id
                : $koraFor->gameIdFromSirTvUrl($match->stream_url);
            if (!$gameId) {
                $this->warn("Match {$match->id}: SirTV URL has no valid match parameter.");
                continue;
            }

            try {
                $payload = $koraFor->fetchGame($gameId);
                // Match-level statistics are provided by KoraFor's separate /stats/{id} endpoint,
                // not by /game/{id} (which contains player-level stats only).
                try {
                    $payload['stats'] = $koraFor->fetchStatistics($gameId);
                } catch (\Throwable $statsError) {
                    Log::notice('KoraFor match statistics fetch failed', [
                        'match_id' => $match->id,
                        'korafor_match_id' => $gameId,
                        'error' => $statsError->getMessage(),
                    ]);
                    $payload['stats'] = [];
                }
                $game = $payload['game'];
                $statusText = mb_strtolower((string) data_get($game, 'statusText', ''));
                $statusShort = mb_strtolower((string) data_get($game, 'shortStatusText', ''));

                $match->korafor_match_id = $gameId;
                $match->korafor_data = $payload;
                $match->korafor_updated_at = now();

                $minute = data_get($game, 'gameTime');
                if (is_numeric($minute)) $match->live_minute = (int) $minute;

                $venue = data_get($game, 'venue.name');
                if (is_string($venue) && trim($venue) !== '') $match->stadium = trim($venue);

                $referee = data_get($game, 'officials.0.name');
                if (is_string($referee) && trim($referee) !== '') $match->referee = trim($referee);

                $home = data_get($game, 'homeCompetitor.score');
                $away = data_get($game, 'awayCompetitor.score');
                if (is_numeric($home)) $match->home_score = (int) $home;
                if (is_numeric($away)) $match->away_score = (int) $away;

                $isFinished = str_contains($statusText, 'finished')
                    || str_contains($statusText, 'انتهت')
                    || in_array($statusShort, ['finished', 'ended', 'انتهت'], true)
                    || !empty($game['justEnded'])
                    || ((int) ($game['statusId'] ?? 0) === 8 && (float) ($game['gameTime'] ?? 0) >= 90);

                if ($isFinished) {
                    $match->status = 'finished';
                } elseif (
                    (is_numeric($minute) && (float) $minute > 0)
                    || str_contains($statusText, 'الشوط')
                    || str_contains($statusText, 'مباشر')
                    || str_contains($statusText, 'استراحة')
                    || str_contains($statusText, 'وقت إضافي')
                    || str_contains($statusText, 'ركلات الترجيح')
                    || in_array($statusShort, ['live', 'ht', '1h', '2h', 'et', 'pen'], true)
                ) {
                    $match->status = 'live';
                }

                $match->save();
                $updated++;
                $this->info("KoraFor updated MatchGame #{$match->id} from game #{$gameId}.");
            } catch (\Throwable $e) {
                Log::warning('KoraFor match update failed', [
                    'match_id' => $match->id,
                    'korafor_match_id' => $gameId,
                    'error' => $e->getMessage(),
                ]);
                $failed++;
                $this->error("Match {$match->id}: {$e->getMessage()}");
            }
        }

        $mode = $this->option('backfill') ? 'backfill' : 'live';
        $this->info("KoraFor {$mode}: updated {$updated}/{$matches->count()} matches; failed: {$failed}.");
        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
