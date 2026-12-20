<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('match_games', function (Blueprint $table) {
            if (!Schema::hasColumn('match_games', 'finished_at')) {
                $table->timestamp('finished_at')->nullable()->index();
            }
        });
    }

    public function down(): void
    {
        Schema::table('match_games', function (Blueprint $table) {
            if (Schema::hasColumn('match_games', 'finished_at')) {
                $table->dropIndex(['finished_at']);
                $table->dropColumn('finished_at');
            }
        });
    }
};
