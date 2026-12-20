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
        'sportapi_fixture_id',
        'sportapi_home_api_side',
        'stream_url',
        'stadium',
        'referee',
        'live_minute',
        'korafor_match_id',
        'korafor_data',
        'korafor_updated_at',
        'finished_at',
    ];

    protected $casts = [
        'starts_at' => 'datetime',
        'api_fixture_id' => 'integer',
        'sportapi_fixture_id' => 'integer',
        'live_minute' => 'integer',
        'korafor_match_id' => 'integer',
        'korafor_data' => 'array',
        'korafor_updated_at' => 'datetime',
        'finished_at' => 'datetime',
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
            if ($match->status === 'finished') {
                if ($match->isDirty('status') || !$match->finished_at) {
                    $match->finished_at = now();
                }
                // Never leave an expired live player attached to a finished match.
                $match->stream_url = null;
            } elseif ($match->isDirty('status')) {
                $match->finished_at = null;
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

        return 'تبدأ قريباً';
    }
}
