
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('match_channels', function (Blueprint $table) {
            $table->id();

            $table->foreignId('match_game_id')
                ->constrained('match_games')
                ->cascadeOnDelete();

            $table->foreignId('channel_id')
                ->constrained('channels')
                ->cascadeOnDelete();

            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('priority')->default(0);

            $table->timestamps();

            $table->unique(['match_game_id', 'channel_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('match_channels');
    }
};
