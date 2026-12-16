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
        'flashscore_match_id',
        'referee',
        'round',
        'venue',
        'flashscore_updated_at',
        'api_fixture_id',
        'stream_url',
    ];

    protected $casts = [
        'starts_at' => 'datetime',
        'api_fixture_id' => 'integer',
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
        return match ($this->status) {
            'live' => 'مباشرة',
            'finished' => 'انتهت',
            'postponed' => 'مؤجلة',
            'cancelled' => 'أُلغيت',
            'interrupted' => 'متوقفة',
            default => !empty($this->stream_url) && $this->starts_at?->isFuture() ? 'تبدأ قريباً' : 'لم تبدأ',
        };
    }
}
