<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('match_games', function (Blueprint $table) {
            if (!Schema::hasColumn('match_games', 'korafor_match_id')) {
                $table->unsignedBigInteger('korafor_match_id')->nullable()->index();
            }
            if (!Schema::hasColumn('match_games', 'korafor_data')) {
                $table->json('korafor_data')->nullable();
            }
            if (!Schema::hasColumn('match_games', 'korafor_updated_at')) {
                $table->timestamp('korafor_updated_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('match_games', function (Blueprint $table) {
            foreach (['korafor_match_id', 'korafor_data', 'korafor_updated_at'] as $column) {
                if (Schema::hasColumn('match_games', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
