<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('testimonials_showcases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->string('customer_name');
            $table->string('customer_location');
            $table->string('recipient_city');
            $table->enum('surprise_tier', ['standard', 'vip', 'vvip'])->index();
            $table->foreignId('artist_id')->nullable()->constrained()->nullOnDelete();
            $table->text('quote');
            $table->unsignedTinyInteger('rating')->default(5);
            $table->enum('media_type', ['photo', 'video'])->default('photo');
            $table->string('media_path');
            $table->string('video_url')->nullable();
            $table->boolean('is_featured')->default(false)->index();
            $table->boolean('is_approved')->default(false)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('testimonials_showcases');
    }
};
