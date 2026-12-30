<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('occasions', function (Blueprint $table) {
            // Tracks the one-time holiday starter upgrade without repeatedly
            // overwriting relationship choices made in the admin panel.
            $table->unsignedTinyInteger('holiday_package_seed_version')->default(0)->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('occasions', function (Blueprint $table) {
            $table->dropColumn('holiday_package_seed_version');
        });
    }
};
