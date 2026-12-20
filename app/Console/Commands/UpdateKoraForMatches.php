<?php

namespace App\Console\Commands;

use App\Models\MatchGame;
use App\Services\KoraForService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class UpdateKoraForMatches extends Command
{
    protected $signature = 'footlive:update-korafor';
    protected $description = 'Refresh KoraFor data for live matches linked through SirTV player URLs';

    public function handle(KoraForService $koraFor): int
    {
        $query = MatchGame::query()
            ->whereNotNull('starts_at')
            ->where('starts_at', '<=', now())
            ->where('starts_at', '>=', now()->subHours(48))
            ->where(function ($eligible) {
                $eligible->whereNotNull('stream_url')
                    ->orWhereNotNull('korafor_match_id');
            })
            ->where(function ($notFinished) {
                $notFinished->whereNull('status')
                    ->orWhere('status', '!=', 'finished');
            });

        // Check every recently started match with a SirTV/KoraFor link,
        // not only rows whose database status already says "live".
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

                $statusId = (int) data_get($game, 'statusId', 0);
                $justEnded = data_get($game, 'justEnded', false);
                $isFinished = $statusId === 3
                    || str_contains($statusText, 'finished')
                    || str_contains($statusText, 'full time')
                    || str_contains($statusText, 'full-time')
                    || str_contains($statusText, 'match ended')
                    || str_contains($statusText, 'انتهت')
                    || str_contains($statusText, 'نهاية المباراة')
                    || in_array($statusShort, ['finished', 'ended', 'ft', 'aet', 'pen', 'after extra time', 'after penalties', 'انتهت'], true)
                    || $justEnded === true
                    || $justEnded === 1
                    || $justEnded === '1'
                    || $justEnded === 'true';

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

        // Safety fallback: a live fixture must not remain live indefinitely when its
        // stream/provider stops responding. Four hours after kickoff is beyond a
        // normal match including extra time and penalties; close stale live rows.
        $staleLive = MatchGame::query()
            ->where('status', 'live')
            ->whereNotNull('starts_at')
            ->where('starts_at', '<=', now()->subHours(4))
            ->get();

        foreach ($staleLive as $staleMatch) {
            $staleMatch->status = 'finished';
            $staleMatch->save(); // MatchGame clears stream_url and sets finished_at.
            $this->warn("MatchGame #{$staleMatch->id}: marked finished by 4-hour safety timeout.");
        }

        $this->info("KoraFor: updated {$updated}/{$matches->count()} matches; stale live closed: {$staleLive->count()}; failed: {$failed}.");
        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
