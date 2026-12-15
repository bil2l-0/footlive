<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('competitions', 'country_flag')) {
            Schema::table('competitions', function (Blueprint $table) {
                $table->string('country_flag')->nullable()->after('country');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('competitions', 'country_flag')) {
            Schema::table('competitions', function (Blueprint $table) {
                $table->dropColumn('country_flag');
            });
        }
    }
};
