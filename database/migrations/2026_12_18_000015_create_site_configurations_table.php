<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_configurations', function (Blueprint $table): void {
            $table->id();
            $table->string('app_title')->default('Kima Gifts');
            $table->string('app_slogan')->default('Thoughtful gifts. Unforgettable moments.');
            $table->string('app_subtitle')->default('Gifts & Surprises');
            $table->string('app_icon_path')->nullable();
            $table->string('admin_title')->default('Kima Gifts · Operations');
            $table->text('contact_address')->nullable();
            $table->string('contact_email')->nullable();
            $table->string('contact_phone', 64)->nullable();
            $table->text('working_hours')->nullable();
            $table->json('social_links')->nullable();
            $table->json('hero_slides')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_configurations');
    }
};
