<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Competition extends Model
{
    protected $fillable = [
        'name',
        'country',
        'country_flag',
        'logo',
        'flashscore_competition_id',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function matches(): HasMany
    {
        return $this->hasMany(MatchGame::class);
    }
}