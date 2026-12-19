<?php

namespace App\Console\Commands;

use App\Models\MatchGame;
use App\Services\KoraLiveService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class SyncKoraLiveMatches extends Command
{
    protected $signature = 'footlive:sync-koralive';
    protected $description = 'Synchronize live match details from KoraLive without changing team logos';

    public function handle(KoraLiveService $kora): int
    {
        $this->info('Starting KoraLive match synchronization...');

        try {
            $links = $kora->fetchMatchLinks();
            if (empty($links)) {
                $this->warn('No match links found on KoraLive homepage.');
                return self::SUCCESS;
            }

            $matches = MatchGame::with(['homeTeam', 'awayTeam', 'competition'])
                ->whereNotNull('starts_at')
                ->where('starts_at', '>=', now('Africa/Casablanca')->subHours(5)->utc())
                ->where('starts_at', '<=', now('Africa/Casablanca')->addHours(30)->utc())
                ->where(function ($q) {
                    $q->whereIn('status', ['scheduled', 'live'])
                      ->orWhereNotNull('koralive_match_id');
                })
                ->get();

            $updated = 0;
            $checked = 0;

            foreach ($matches as $match) {
                if (!$match->homeTeam || !$match->awayTeam) {
                    continue;
                }

                $link = null;

                if ($match->koralive_match_id) {
                    $link = collect($links)->firstWhere('id', (string) $match->koralive_match_id);
                    $link ??= [
                        'id' => (string) $match->koralive_match_id,
                        'url' => 'https://koralive.com/en/match/' . $match->koralive_match_id,
                    ];
                } else {
                    $link = $kora->linkMatches(
                        $links,
                        $match->homeTeam->name,
                        $match->awayTeam->name
                    );
                }

                if (!$link) {
                    continue;
                }

                $alreadyLinked = MatchGame::where('koralive_match_id', (string) $link['id'])
                    ->where('id', '!=', $match->id)
                    ->exists();
                if ($alreadyLinked) {
                    continue;
                }

                $data = $kora->fetchMatch((string) $link['id'], $link['url']);
                $checked++;

                if (!$data) {
                    continue;
                }

                $changes = [
                    'koralive_match_id' => (string) $link['id'],
                    'koralive_data' => $data,
                ];

                if (!empty($data['stadium'])) {
                    $changes['stadium'] = $data['stadium'];
                }

                if (!empty($data['referee'])) {
                    $changes['referee'] = $data['referee'];
                }

                if (isset($data['minute'])) {
                    $changes['live_minute'] = $data['minute'];
                }

                // Do not let KoraLive overwrite scores before kickoff or
                // compete with API-Football for matches already linked to it.
                $matchStarted = $match->starts_at && $match->starts_at->lte(now('UTC'));
                if (
                    (int) $match->api_fixture_id <= 0 &&
                    $matchStarted &&
                    in_array($data['status'] ?? null, ['live', 'finished'], true) &&
                    !empty($data['score'])
                ) {
                    $changes['home_score'] = $data['score']['home'];
                    $changes['away_score'] = $data['score']['away'];
                }

                // KoraLive can update live and finished states, but must never
                // revert a finished match back to live/scheduled.
                $sourceStatus = $data['status'] ?? null;

                if ($match->status !== 'finished') {
                    if ($sourceStatus === 'finished') {
                        $changes['status'] = 'finished';
                        $changes['stream_url'] = null;
                    } elseif ($sourceStatus === 'live') {
                        $changes['status'] = 'live';
                    } elseif ($sourceStatus === 'scheduled' && $match->status !== 'live') {
                        $changes['status'] = 'scheduled';
                    }
                }

                // Deliberately do not update either team logo or team name.
                $match->fill($changes);

                if ($match->isDirty()) {
                    $match->save();
                    $updated++;
                    $this->line(
                        "Updated #{$match->id}: {$match->homeTeam->name} vs {$match->awayTeam->name}"
                    );
                }
            }

            $this->info("KoraLive pages checked: {$checked}");
            $this->info("FootLive matches updated: {$updated}");
            return self::SUCCESS;
        } catch (Throwable $e) {
            Log::error('KoraLive sync failed', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);
            $this->error('KoraLive sync failed: ' . $e->getMessage());
            return self::FAILURE;
        }
    }
}
