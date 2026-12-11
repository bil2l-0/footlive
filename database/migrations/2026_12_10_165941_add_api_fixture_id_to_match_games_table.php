
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('match_games', function (Blueprint $table) {
            $table->unsignedBigInteger('api_fixture_id')
                ->nullable()
                ->unique();
        });
    }

    public function down(): void
    {
        Schema::table('match_games', function (Blueprint $table) {
            $table->dropUnique(['api_fixture_id']);
            $table->dropColumn('api_fixture_id');
        });
    }
};