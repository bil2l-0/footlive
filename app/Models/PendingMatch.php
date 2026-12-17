<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PendingMatch extends Model
{
    protected $fillable = [
        'external_id',
        'home_team_name',
        'away_team_name',
        'home_team_source_name',
        'away_team_source_name',
        'home_team_logo',
        'away_team_logo',
        'competition_name',
        'competition_source_name',
        'competition_logo',
        'country',
        'country_flag',
        'competition_type',
        'starts_at',
        'source_url',
        'review_status',
        'match_game_id',
        'approved_at',
        'last_seen_at',
        'raw_data',
    ];

    protected $casts = [
        'starts_at' => 'datetime',
        'approved_at' => 'datetime',
        'last_seen_at' => 'datetime',
        'raw_data' => 'array',
    ];

    public function matchGame(): BelongsTo
    {
        return $this->belongsTo(MatchGame::class);
    }
}