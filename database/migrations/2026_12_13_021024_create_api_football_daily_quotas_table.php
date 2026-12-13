<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_football_daily_quotas', function (Blueprint $table) {
            $table->id();
            $table->string('account', 20);
            $table->date('quota_date');
            $table->unsignedInteger('used_requests')->default(0);
            $table->timestamps();

            $table->unique(['account', 'quota_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_football_daily_quotas');
    }
};