<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('match_games', function (Blueprint $table) {
            $table->unsignedBigInteger('api_home_team_id')->nullable();
            $table->unsignedBigInteger('api_away_team_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('match_games', function (Blueprint $table) {
            $table->dropColumn(['api_home_team_id', 'api_away_team_id']);
        });
    }
};
