<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pending_matches', function (Blueprint $table) {
            if (!Schema::hasColumn('pending_matches', 'country')) {
                $table->string('country')->nullable()->after('competition_logo');
            }
            if (!Schema::hasColumn('pending_matches', 'country_flag')) {
                $table->string('country_flag')->nullable()->after('country');
            }
            if (!Schema::hasColumn('pending_matches', 'competition_type')) {
                $table->string('competition_type')->nullable()->after('country_flag');
            }
        });
    }

    public function down(): void
    {
        Schema::table('pending_matches', function (Blueprint $table) {
            foreach (['competition_type', 'country_flag', 'country'] as $column) {
                if (Schema::hasColumn('pending_matches', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
