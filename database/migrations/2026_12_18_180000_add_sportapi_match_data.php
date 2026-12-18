<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('match_games', function (Blueprint $table) {
            $table->unsignedBigInteger('sportapi_fixture_id')->nullable()->index()->after('api_fixture_id');
            $table->string('sportapi_home_api_side', 8)->nullable()->after('sportapi_fixture_id');
        });

        Schema::create('sportapi_daily_quotas', function (Blueprint $table) {
            $table->id();
            $table->date('quota_date')->unique();
            $table->unsignedInteger('used_requests')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sportapi_daily_quotas');
        Schema::table('match_games', function (Blueprint $table) {
            $table->dropIndex(['sportapi_fixture_id']);
            $table->dropColumn(['sportapi_fixture_id', 'sportapi_home_api_side']);
        });
    }
};
