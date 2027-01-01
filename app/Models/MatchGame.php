<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class MatchGame extends Model
{
    protected $fillable = [
        'competition_id',
        'home_team_id',
        'away_team_id',
        'starts_at',
        'status',
        'home_score',
        'away_score',
        'external_id',
        'api_fixture_id',
        'api_home_team_id',
        'api_away_team_id',
        'sportapi_fixture_id',
        'sportapi_home_api_side',
        'stream_url',
        'stadium',
        'stadium_en',
        'referee',
        'referee_en',
        'live_minute',
        'korafor_match_id',
        'korafor_data',
        'korafor_updated_at',
        'korafor_link_verified_at',
        'korafor_reversed',
        'finished_at',
        'ended_at',
    ];

    protected $casts = [
        'starts_at' => 'datetime',
        'api_fixture_id' => 'integer',
        'sportapi_fixture_id' => 'integer',
        'live_minute' => 'integer',
        'korafor_match_id' => 'integer',
        'korafor_data' => 'array',
        'korafor_updated_at' => 'datetime',
        'korafor_link_verified_at' => 'datetime',
        'korafor_reversed' => 'boolean',
        'finished_at' => 'datetime',
        'ended_at' => 'datetime',
    ];

    /**
     * Initialize a missing score to 0-0 exactly when a match first becomes
     * live. Never overwrite a score already supplied by a live-data provider.
     * This covers all Eloquent save paths used by the bots and admin.
     */
    protected static function booted(): void
    {
        static::saving(function (MatchGame $match): void {
            $isNewLiveMatch = !$match->exists && $match->status === 'live';
            $justBecameLive = $match->exists
                && $match->status === 'live'
                && $match->isDirty('status');

            if ($isNewLiveMatch || $justBecameLive) {
                // Reset only scores that were not explicitly supplied in this save.
                // This lets the API set the real score in the same update that marks
                // the fixture live, while clearing any stale pre-live score otherwise.
                if (!$match->isDirty('home_score')) {
                    $match->home_score = 0;
                }
                if (!$match->isDirty('away_score')) {
                    $match->away_score = 0;
                }
            }

            // Record the exact moment a provider/admin confirms full-time.
            // Keep it stable on later score/statistics updates.
            if (in_array(strtolower((string) $match->status), ['finished', 'ft', 'aet', 'pen', 'pens'], true)) {
                if ($match->isDirty('status') || !$match->finished_at) {
                    $match->finished_at = now();
                }
                // Start the 3-minute player grace period once, at first confirmed full-time.
                if (!$match->ended_at) {
                    $match->ended_at = now();
                }
            } elseif ($match->isDirty('status')) {
                $match->finished_at = null;
                $match->ended_at = null;
            }
        });
    }

    public function competition(): BelongsTo
    {
        return $this->belongsTo(Competition::class);
    }

    public function homeTeam(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'home_team_id');
    }

    public function awayTeam(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'away_team_id');
    }

    public function channels(): BelongsToMany
    {
        return $this->belongsToMany(
            Channel::class,
            'match_channels',
            'match_game_id',
            'channel_id'
        )
        ->withPivot('is_active', 'priority')
        ->withTimestamps();
    }

    public function getStadiumLocalizedAttribute(): ?string
    {
        return app()->getLocale() === 'ar'
            ? ($this->stadium ?: $this->stadium_en)
            : ($this->stadium_en ?: $this->stadium);
    }

    public function getRefereeLocalizedAttribute(): ?string
    {
        return app()->getLocale() === 'ar'
            ? ($this->referee ?: $this->referee_en)
            : ($this->referee_en ?: $this->referee);
    }

    public function getIsFinishedAttribute(): bool
    {
        return in_array(strtolower(trim((string) $this->status)), [
            'finished', 'ft', 'aet', 'pens', 'after extra time', 'after penalties',
        ], true);
    }

    public function getPlayerSecondsLeftAttribute(): int
    {
        if (!$this->ended_at) {
            return 0;
        }

        $deadline = $this->ended_at->copy()->addMinutes(3)->getTimestamp();

        return max(0, $deadline - now()->getTimestamp());
    }

    public function getShowPlayerAttribute(): bool
    {
        if (!$this->is_finished) {
            return true;
        }

        // Older finished records have no ended_at: hide their player immediately.
        return $this->player_seconds_left > 0;
    }

    public function getDisplayStatusAttribute(): string
    {
        if ($this->status === 'finished') {
            return 'انتهت';
        }

        if (empty($this->stream_url)) {
            return 'لم تبدأ';
        }

        if ($this->starts_at && $this->starts_at->lte(now())) {
            return 'مباشرة';
        }

        if ($this->starts_at && $this->starts_at->lte(now()->addMinutes(15))) {
            return 'تبدأ قريباً';
        }

        return 'لم تبدأ';
    }
}
