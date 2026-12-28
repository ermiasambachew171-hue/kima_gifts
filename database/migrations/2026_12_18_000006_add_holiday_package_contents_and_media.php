<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('surprise_package_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('surprise_package_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('quantity')->default(1);
            // Canonical attribute ID => option ID map. The server owns these
            // values during quoting; customers cannot override them.
            $table->json('selected_options')->nullable();
            $table->timestamps();
            $table->unique(['surprise_package_id', 'product_id'], 'package_product_unique');
        });

        Schema::table('occasions', function (Blueprint $table) {
            $table->string('video_path')->nullable()->after('image_path');
            $table->string('video_url')->nullable()->after('video_path');
        });
    }

    public function down(): void
    {
        Schema::table('occasions', function (Blueprint $table) {
            $table->dropColumn(['video_path', 'video_url']);
        });

        Schema::dropIfExists('surprise_package_items');
    }
};
