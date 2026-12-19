<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('occasions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description');
            $table->string('image_path')->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_featured')->default(false)->index();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('occasion_product', function (Blueprint $table) {
            $table->foreignId('occasion_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->primary(['occasion_id', 'product_id']);
        });

        Schema::create('occasion_surprise_package', function (Blueprint $table) {
            $table->foreignId('occasion_id')->constrained()->cascadeOnDelete();
            $table->foreignId('surprise_package_id')->constrained()->cascadeOnDelete();
            $table->primary(['occasion_id', 'surprise_package_id']);
        });

        Schema::create('occasion_package_addon', function (Blueprint $table) {
            $table->foreignId('occasion_id')->constrained()->cascadeOnDelete();
            $table->foreignId('package_addon_id')->constrained()->cascadeOnDelete();
            $table->primary(['occasion_id', 'package_addon_id']);
        });

        Schema::create('occasion_artist', function (Blueprint $table) {
            $table->foreignId('occasion_id')->constrained()->cascadeOnDelete();
            $table->foreignId('artist_id')->constrained()->cascadeOnDelete();
            $table->primary(['occasion_id', 'artist_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('occasion_artist');
        Schema::dropIfExists('occasion_package_addon');
        Schema::dropIfExists('occasion_surprise_package');
        Schema::dropIfExists('occasion_product');
        Schema::dropIfExists('occasions');
    }
};
