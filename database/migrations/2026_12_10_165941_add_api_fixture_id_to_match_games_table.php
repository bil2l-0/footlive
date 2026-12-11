
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('match_games', 'api_fixture_id')) {
            Schema::table('match_games', function (Blueprint $table) {
                $table->unsignedBigInteger('api_fixture_id')
                    ->nullable()
                    ->unique();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('match_games', 'api_fixture_id')) {
            Schema::table('match_games', function (Blueprint $table) {
                $table->dropColumn('api_fixture_id');
            });
        }
    }
};
