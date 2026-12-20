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
        $matches = MatchGame::query()
            ->where('status', 'live')
            ->whereNotNull('stream_url')
            ->whereNotNull('starts_at')
            ->where('starts_at', '<=', now())
            ->get();

        $updated = 0;
        foreach ($matches as $match) {
            $gameId = $koraFor->gameIdFromSirTvUrl($match->stream_url);
            if (!$gameId) {
                $this->warn("Match {$match->id}: SirTV URL has no valid match parameter.");
                continue;
            }

            try {
                $payload = $koraFor->fetchGame($gameId);
                $game = $payload['game'];
                $statusText = mb_strtolower((string) data_get($game, 'status.description', data_get($game, 'status', '')));
                $statusShort = mb_strtolower((string) data_get($game, 'status.type', ''));

                $match->korafor_match_id = $gameId;
                $match->korafor_data = $payload;
                $match->korafor_updated_at = now();

                $minute = data_get($game, 'status.minute', data_get($game, 'minute'));
                if (is_numeric($minute)) $match->live_minute = (int) $minute;

                $venue = data_get($game, 'venue.name');
                if (is_string($venue) && trim($venue) !== '') $match->stadium = trim($venue);

                $referee = data_get($game, 'officials.0.name');
                if (is_string($referee) && trim($referee) !== '') $match->referee = trim($referee);

                $home = data_get($game, 'homeScore.current', data_get($game, 'homeScore'));
                $away = data_get($game, 'awayScore.current', data_get($game, 'awayScore'));
                if (is_numeric($home)) $match->home_score = (int) $home;
                if (is_numeric($away)) $match->away_score = (int) $away;

                if (str_contains($statusText, 'finished') || str_contains($statusText, 'انتهت') || in_array($statusShort, ['finished', 'ended'], true)) {
                    $match->status = 'finished';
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
                $this->error("Match {$match->id}: {$e->getMessage()}");
            }
        }

        $this->info("KoraFor updated {$updated}/{$matches->count()} live matches.");
        return self::SUCCESS;
    }
}
