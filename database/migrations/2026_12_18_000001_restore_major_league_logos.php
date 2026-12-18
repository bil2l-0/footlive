<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('competitions') || !Schema::hasColumn('competitions', 'logo')) {
            return;
        }

        $logos = [
            'Premier League' => 'https://media.api-sports.io/football/leagues/39.png',
            'La Liga' => 'https://media.api-sports.io/football/leagues/140.png',
            'Serie A' => 'https://media.api-sports.io/football/leagues/135.png',
            'Bundesliga' => 'https://media.api-sports.io/football/leagues/78.png',
            'Ligue 1' => 'https://media.api-sports.io/football/leagues/61.png',
            'Primeira Liga' => 'https://media.api-sports.io/football/leagues/94.png',
            'Eredivisie' => 'https://media.api-sports.io/football/leagues/88.png',
        ];

        foreach ($logos as $name => $logo) {
            DB::table('competitions')
                ->whereRaw('LOWER(REPLACE(REPLACE(name, \' \', \'\'), \'-\', \'\')) = ?', [
                    strtolower(str_replace([' ', '-'], '', $name)),
                ])
                ->where(function ($query) {
                    $query->whereNull('logo')->orWhere('logo', '');
                })
                ->update(['logo' => $logo]);
        }
    }

    public function down(): void
    {
        // Keep restored competition logos when rolling back this data migration.
    }
};
