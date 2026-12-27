<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Competition extends Model
{
    protected $fillable = [
        'name',
        'country',
        'country_flag',
        'competition_type',
        'logo',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /**
     * Resolve official logos for the seven major leagues at read time.
     * This works even when a production database row has a blank or stale logo.
     */
    public function getNameAttribute($value): string
    {
        $sourceName = trim((string) $value);

        // Keep French Cup names in English even when an old imported row is Arabic.
        if (mb_stripos($sourceName, 'كأس فرنسا') !== false || mb_stripos($sourceName, 'كاس فرنسا') !== false) {
            return 'Coupe de France';
        }

        return $sourceName;
    }

    public function getLogoAttribute($value): ?string
    {
        $name = trim((string) ($this->attributes['name'] ?? ''));

        // Arabic source names must be recognized before ASCII normalization.
        if (mb_stripos($name, 'كأس فرنسا') !== false || mb_stripos($name, 'كاس فرنسا') !== false) {
            return 'https://media.api-sports.io/football/leagues/66.png';
        }

        // Distinguish Saudi competitions while the original database name is still Arabic.
        if (
            mb_stripos($name, 'كأس السوبر السعودي') !== false ||
            mb_stripos($name, 'كاس السوبر السعودي') !== false ||
            mb_stripos($name, 'السوبر السعودي') !== false
        ) {
            return 'https://media.api-sports.io/football/leagues/536.png';
        }

        if (
            mb_stripos($name, 'الدوري السعودي') !== false ||
            mb_stripos($name, 'دوري روشن') !== false ||
            mb_stripos($name, 'دوري المحترفين السعودي') !== false
        ) {
            return 'https://media.api-sports.io/football/leagues/307.png';
        }

        if (mb_stripos($name, 'الدوري المصري') !== false) {
            return 'https://media.api-sports.io/football/leagues/233.png';
        }

        // Ignore stage suffixes such as " - Group Stage".
        $normalized = Str::lower(
            preg_replace('/[^a-z0-9]/i', '', Str::ascii(Str::before($name, ' - ')))
        );

        $officialLogos = [
            'premierleague' => 'https://media.api-sports.io/football/leagues/39.png',
            'englishpremierleague' => 'https://media.api-sports.io/football/leagues/39.png',
            'epl' => 'https://media.api-sports.io/football/leagues/39.png',
            'egyptianpremierleague' => 'https://media.api-sports.io/football/leagues/233.png',
            'laliga' => 'https://media.api-sports.io/football/leagues/140.png',
            'laligaprofessionalfootballleague' => 'https://media.api-sports.io/football/leagues/140.png',
            'seriea' => 'https://media.api-sports.io/football/leagues/135.png',
            'italianseriea' => 'https://media.api-sports.io/football/leagues/135.png',
            'bundesliga' => 'https://media.api-sports.io/football/leagues/78.png',
            'germanbundesliga' => 'https://media.api-sports.io/football/leagues/78.png',
            'ligue1' => 'https://media.api-sports.io/football/leagues/61.png',
            'frenchligue1' => 'https://media.api-sports.io/football/leagues/61.png',
            'primeiraliga' => 'https://media.api-sports.io/football/leagues/94.png',
            'ligaportugal' => 'https://media.api-sports.io/football/leagues/94.png',
            'eredivisie' => 'https://media.api-sports.io/football/leagues/88.png',
            'dutcheredivisie' => 'https://media.api-sports.io/football/leagues/88.png',

            // The group-stage suffix is a display label, not a separate league.
            'cafchampionsleague' => 'https://media.api-sports.io/football/leagues/12.png',
            'totalenergiescafchampionsleague' => 'https://media.api-sports.io/football/leagues/12.png',
            'coupedefrance' => 'https://media.api-sports.io/football/leagues/66.png',
            'frenchcup' => 'https://media.api-sports.io/football/leagues/66.png',
            'francecup' => 'https://media.api-sports.io/football/leagues/66.png',
            // Saudi Pro League is league 307; keep it separate from Saudi Super Cup (536).
            'saudiproleague' => 'https://media.api-sports.io/football/leagues/307.png',
            'saudiroshnleague' => 'https://media.api-sports.io/football/leagues/307.png',
            'saudileague' => 'https://media.api-sports.io/football/leagues/307.png',
            'proleague' => 'https://media.api-sports.io/football/leagues/307.png',
            'saudisupercup' => 'https://media.api-sports.io/football/leagues/536.png',
            'saudisupercupsemifinals' => 'https://media.api-sports.io/football/leagues/536.png',
            'supercupsaudiarabia' => 'https://media.api-sports.io/football/leagues/536.png',
        ];

        // Exact names only: "Egyptian Premier League" must not match "Premier League".
        if (isset($officialLogos[$normalized])) {
            return $officialLogos[$normalized];
        }

        return $value;
    }

    public function matches(): HasMany
    {
        return $this->hasMany(MatchGame::class);
    }
}
