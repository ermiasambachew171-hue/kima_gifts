<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_feedbacks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('product_quality_rating');
            $table->unsignedTinyInteger('gift_presentation_rating');
            $table->unsignedTinyInteger('delivery_service_rating');
            $table->unsignedTinyInteger('surprise_experience_rating');
            $table->unsignedTinyInteger('artist_participation_rating')->nullable();
            $table->unsignedTinyInteger('overall_rating');
            $table->text('comment')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_feedbacks');
    }
};
