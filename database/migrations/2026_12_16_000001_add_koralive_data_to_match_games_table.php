<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The production database may already contain some of these columns
        // (for example, after a partially applied/manual schema update).
        // Add only missing columns so deployment migrations are safe to retry.
        if (! Schema::hasColumn('match_games', 'koralive_match_id')) {
            Schema::table('match_games', function (Blueprint $table) {
                $table->string('koralive_match_id')->nullable()->unique();
            });
        }

        if (! Schema::hasColumn('match_games', 'stadium')) {
            Schema::table('match_games', function (Blueprint $table) {
                $table->string('stadium')->nullable();
            });
        }

        if (! Schema::hasColumn('match_games', 'referee')) {
            Schema::table('match_games', function (Blueprint $table) {
                $table->string('referee')->nullable();
            });
        }

        if (! Schema::hasColumn('match_games', 'live_minute')) {
            Schema::table('match_games', function (Blueprint $table) {
                $table->unsignedSmallInteger('live_minute')->nullable();
            });
        }

        if (! Schema::hasColumn('match_games', 'koralive_data')) {
            Schema::table('match_games', function (Blueprint $table) {
                $table->json('koralive_data')->nullable();
            });
        }
    }

    public function down(): void
    {
        // Intentionally keep these columns on rollback: some may have existed
        // before this migration ran on production, so dropping them could
        // destroy existing match data.
    }
};
