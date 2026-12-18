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
        'sportapi_home_api_side',
        'stream_url',
        'stadium',
        'referee',
        'live_minute',
    ];

    protected $casts = [
        'starts_at' => 'datetime',
        'api_fixture_id' => 'integer',
        'sportapi_fixture_id' => 'integer',
        'live_minute' => 'integer',
    ];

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
