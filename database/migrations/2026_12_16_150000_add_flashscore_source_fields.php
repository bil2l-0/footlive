<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('match_games', function (Blueprint $table) {
            if (!Schema::hasColumn('match_games', 'flashscore_match_id')) {
                $table->string('flashscore_match_id')->nullable()->unique();
            }
            if (!Schema::hasColumn('match_games', 'referee')) {
                $table->string('referee')->nullable();
            }
            if (!Schema::hasColumn('match_games', 'round')) {
                $table->string('round')->nullable();
            }
            if (!Schema::hasColumn('match_games', 'venue')) {
                $table->string('venue')->nullable();
            }
            if (!Schema::hasColumn('match_games', 'flashscore_updated_at')) {
                $table->timestamp('flashscore_updated_at')->nullable();
            }
        });

        Schema::table('teams', function (Blueprint $table) {
            if (!Schema::hasColumn('teams', 'flashscore_team_id')) {
                $table->string('flashscore_team_id')->nullable()->unique();
            }
        });

        Schema::table('competitions', function (Blueprint $table) {
            if (!Schema::hasColumn('competitions', 'flashscore_competition_id')) {
                $table->string('flashscore_competition_id')->nullable()->unique();
            }
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('match_games', 'flashscore_match_id')) {
            Schema::table('match_games', function (Blueprint $table) {
                $table->dropUnique(['flashscore_match_id']);
            });
        }

        $matchColumns = array_filter([
            'flashscore_match_id',
            'referee',
            'round',
            'venue',
            'flashscore_updated_at',
        ], fn (string $column) => Schema::hasColumn('match_games', $column));

        if ($matchColumns) {
            Schema::table('match_games', function (Blueprint $table) use ($matchColumns) {
                $table->dropColumn(array_values($matchColumns));
            });
        }

        if (Schema::hasColumn('teams', 'flashscore_team_id')) {
            Schema::table('teams', function (Blueprint $table) {
                $table->dropUnique(['flashscore_team_id']);
                $table->dropColumn('flashscore_team_id');
            });
        }

        if (Schema::hasColumn('competitions', 'flashscore_competition_id')) {
            Schema::table('competitions', function (Blueprint $table) {
                $table->dropUnique(['flashscore_competition_id']);
                $table->dropColumn('flashscore_competition_id');
            });
        }
    }
};
