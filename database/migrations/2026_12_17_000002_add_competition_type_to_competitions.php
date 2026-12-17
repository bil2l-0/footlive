<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('competitions', 'competition_type')) {
            Schema::table('competitions', function (Blueprint $table) {
                $table->string('competition_type')->nullable()->after('country_flag');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('competitions', 'competition_type')) {
            Schema::table('competitions', function (Blueprint $table) {
                $table->dropColumn('competition_type');
            });
        }
    }
};
