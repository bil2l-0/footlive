<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('match_games', 'koralive_match_id')
            && !Schema::hasColumn('match_games', 'aiscore_match_id')) {
            Schema::table('match_games', function (Blueprint $table) {
                $table->renameColumn('koralive_match_id', 'aiscore_match_id');
            });
        }

        if (Schema::hasColumn('match_games', 'koralive_data')
            && !Schema::hasColumn('match_games', 'aiscore_data')) {
            Schema::table('match_games', function (Blueprint $table) {
                $table->renameColumn('koralive_data', 'aiscore_data');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('match_games', 'aiscore_match_id')
            && !Schema::hasColumn('match_games', 'koralive_match_id')) {
            Schema::table('match_games', function (Blueprint $table) {
                $table->renameColumn('aiscore_match_id', 'koralive_match_id');
            });
        }

        if (Schema::hasColumn('match_games', 'aiscore_data')
            && !Schema::hasColumn('match_games', 'koralive_data')) {
            Schema::table('match_games', function (Blueprint $table) {
                $table->renameColumn('aiscore_data', 'koralive_data');
            });
        }
    }
};
