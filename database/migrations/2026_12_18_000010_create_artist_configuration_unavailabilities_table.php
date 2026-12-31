<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('artist_configuration_unavailabilities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('artist_id')->constrained()->cascadeOnDelete();
            $table->date('unavailable_date');
            // Portable references avoid SQLite rebuilding a parent table while
            // legacy orders still reference it during a migration transaction.
            $table->unsignedBigInteger('surprise_package_id');
            $table->unsignedBigInteger('service_package_id');
            $table->unsignedBigInteger('artist_service_id');
            $table->string('reason')->nullable();
            $table->timestamps();
            $table->unique([
                'artist_id', 'unavailable_date', 'surprise_package_id',
                'service_package_id', 'artist_service_id',
            ], 'artist_configuration_date_unique');
            $table->index(['surprise_package_id', 'service_package_id', 'artist_service_id'], 'artist_configuration_lookup');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('artist_configuration_unavailabilities');
    }
};
