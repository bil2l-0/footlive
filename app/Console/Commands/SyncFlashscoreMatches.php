<?php

namespace App\\Console\\Commands;

use App\\Services\\FlashscoreService;
use Illuminate\\Console\\Command;
use Illuminate\\Support\\Facades\\Cache;
use Throwable;

class SyncFlashscoreMatches extends Command
{
    protected $signature = 'footlive:sync-flashscore';

    protected $description = 'Synchronize FootLive core fixtures from Flashscore';

    public function handle(FlashscoreService $flashscore): int
    {
        $lock = Cache::lock('footlive:flashscore-sync', 240);

        if (!$lock->get()) {
            $this->warn('Flashscore sync is already running.');
            return self::SUCCESS;
        }

        try {
            $result = $flashscore->syncWindow();

            $this->info('Flashscore synchronization completed.');
            $this->line('Matches seen: ' . $result['matches_seen']);
            $this->line('Created: ' . $result['matches_created']);
            $this->line('Updated: ' . $result['matches_updated']);

            foreach ($result['days'] as $day) {
                $label = match ($day['offset']) {
                    -1 => 'Yesterday',
                    0 => 'Today',
                    1 => 'Tomorrow',
                    default => (string) $day['offset'],
                };
                $this->line("{$label}: {$day['matches']} matches");
            }

            foreach ($result['errors'] as $error) {
                $this->warn($error);
            }

            return empty($result['days']) ? self::FAILURE : self::SUCCESS;
        } catch (Throwable $e) {
            report($e);
            $this->error('Flashscore sync failed: ' . $e->getMessage());
            return self::FAILURE;
        } finally {
            $lock->release();
        }
    }
}
