<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\PendingMatch;
use App\Models\MatchGame;
use Symfony\Component\Process\Process;

class CheckMatchStreams extends Command
{
    protected $signature = 'footlive:check-streams';

    protected $description = 'Check and save available match streams';

    public function handle(): int
    {
        $matches = PendingMatch::whereNotNull('match_game_id')
            ->whereNotNull('source_url')
            ->where('starts_at', '<=', now()->addMinutes(30))
            ->where('starts_at', '>=', now()->subMinutes(30))
            ->get();

        foreach ($matches as $pending) {
            $match = MatchGame::find($pending->match_game_id);

            // Never search for or attach a stream to a finished match.
            if (!$match || $match->status === 'finished' || !empty($match->stream_url)) {
                continue;
            }

            $this->info(
                "Checking: {$pending->home_team_name} vs {$pending->away_team_name}"
            );

            try {
                $process = new Process([
                    'node',
                    base_path('scripts/find-stream.cjs'),
                    $pending->source_url
                ]);

                $process->setTimeout(90);
                $process->run();

                if (!$process->isSuccessful()) {
                    $this->error($process->getErrorOutput());
                    continue;
                }

                $result = json_decode($process->getOutput(), true);
                $url = $result['stream_url'] ?? null;

                if (!$url) {
                    $this->line('No publicly available stream yet. Retry later.');
                    continue;
                }

                $parsed = parse_url($url);
                parse_str($parsed['query'] ?? '', $params);

                if (
                    ($parsed['path'] ?? '') !== '/playerv5.php' ||
                    empty($params['match']) ||
                    empty($params['key'])
                ) {
                    $this->warn('Invalid player URL.');
                    continue;
                }

                // Re-check the database state in case the match finished
                // while the external stream lookup was running.
                $match->refresh();

                if ($match->status === 'finished' || !empty($match->stream_url)) {
                    $this->warn('Match finished or stream already saved; ignoring result.');
                    continue;
                }

                // SirTV only provides stream availability. Flashscore owns
                // match status, so this command must never set a match to live.
                $match->stream_url = $url;
                $match->save();

                $this->info('Stream saved for match #' . $match->id);

            } catch (\Throwable $e) {
                $this->error($e->getMessage());
            }
        }

        return self::SUCCESS;
    }
}
