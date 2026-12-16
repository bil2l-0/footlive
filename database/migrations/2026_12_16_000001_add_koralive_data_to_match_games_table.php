<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('match_games', function (Blueprint $table) {
            $table->string('koralive_match_id')->nullable()->unique();
            $table->string('stadium')->nullable();
            $table->string('referee')->nullable();
            $table->unsignedSmallInteger('live_minute')->nullable();
            $table->json('koralive_data')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('match_games', function (Blueprint $table) {
            $table->dropUnique(['koralive_match_id']);
            $table->dropColumn([
                'koralive_match_id',
                'stadium',
                'referee',
                'live_minute',
                'koralive_data',
            ]);
        });
    }
};
