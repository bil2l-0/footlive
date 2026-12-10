
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pending_matches', function (Blueprint $table) {
            $table->id();

            $table->string('external_id')->unique();

            $table->string('home_team_name')->nullable();
            $table->string('away_team_name')->nullable();

            $table->string('home_team_source_name')->nullable();
            $table->string('away_team_source_name')->nullable();

            $table->string('home_team_logo')->nullable();
            $table->string('away_team_logo')->nullable();

            $table->string('competition_name')->nullable();
            $table->string('competition_source_name')->nullable();
            $table->string('competition_logo')->nullable();

            $table->dateTime('starts_at');

            $table->text('source_url')->nullable();

            $table->string('review_status')->default('pending');

            $table->foreignId('match_game_id')
                ->nullable()
                ->constrained('match_games')
                ->nullOnDelete();

            $table->timestamp('approved_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();

            $table->json('raw_data')->nullable();

            $table->timestamps();

            $table->index(['review_status', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pending_matches');
    }
};
