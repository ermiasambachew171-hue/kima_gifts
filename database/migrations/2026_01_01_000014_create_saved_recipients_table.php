<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saved_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('phone', 32);
            $table->string('delivery_city');
            $table->string('sub_city');
            $table->string('nearby_landmark')->nullable();
            $table->text('delivery_address')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'phone'], 'saved_recipient_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_recipients');
    }
};
