<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('surprise_packages', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->enum('package_type', ['gift_bundle', 'service_tier'])->index();
            // Only the three global service tiers use this value. Its unique
            // nullable definition permits any number of independent bundles.
            $table->enum('tier_level', ['standard', 'vip', 'vvip'])->nullable()->unique();
            $table->string('tagline');
            $table->text('description');
            $table->decimal('price_etb', 12, 2)->default(0);
            $table->decimal('price_usd', 10, 2)->default(0);
            $table->json('occasion_services')->nullable();
            $table->boolean('is_popular')->default(false);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('surprise_packages');
    }
};
