<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Channel extends Model
{
    protected $fillable = [
        'name',
        'logo',
        'stream_url',
        'stream_type',
        'language',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function matches(): BelongsToMany
    {
        return $this->belongsToMany(
            MatchGame::class,
            'match_channels',
            'channel_id',
            'match_game_id'
        )->withPivot('is_active', 'priority')
         ->withTimestamps();
    }
}