<?php

namespace Tests\Unit;

use App\Models\MatchGame;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class MatchGamePlayerVisibilityTest extends TestCase
{
    public function test_player_remains_visible_during_three_minute_full_time_grace_period(): void
    {
        $match = new MatchGame();
        $match->status = 'finished';
        $match->ended_at = Carbon::now()->subMinutes(2);

        $this->assertTrue($match->show_player);
    }

    public function test_player_is_hidden_after_three_minute_full_time_grace_period(): void
    {
        $match = new MatchGame();
        $match->status = 'finished';
        $match->ended_at = Carbon::now()->subMinutes(4);

        $this->assertFalse($match->show_player);
        $this->assertSame(0, $match->player_seconds_left);
    }

    public function test_penalty_shootout_status_keeps_match_and_player_active(): void
    {
        $match = new MatchGame();
        $match->status = 'pen';

        $this->assertFalse($match->is_finished);
        $this->assertTrue($match->show_player);
    }

    public function test_old_finished_match_without_end_timestamp_hides_player(): void
    {
        $match = new MatchGame();
        $match->status = 'finished';

        $this->assertFalse($match->show_player);
    }
}
