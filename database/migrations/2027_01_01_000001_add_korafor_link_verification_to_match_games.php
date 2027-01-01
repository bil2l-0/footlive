<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('match_games', function (Blueprint $table) {
            if (!Schema::hasColumn('match_games', 'korafor_link_verified_at')) {
                $table->timestamp('korafor_link_verified_at')->nullable();
            }
            if (!Schema::hasColumn('match_games', 'korafor_reversed')) {
                $table->boolean('korafor_reversed')->default(false);
            }
        });
    }

    public function down(): void
    {
        Schema::table('match_games', function (Blueprint $table) {
            foreach (['korafor_link_verified_at', 'korafor_reversed'] as $column) {
                if (Schema::hasColumn('match_games', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
