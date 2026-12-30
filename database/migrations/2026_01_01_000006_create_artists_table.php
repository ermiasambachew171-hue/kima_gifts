<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('artists', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('stage_name')->nullable();
            $table->enum('role_type', ['musician', 'actor', 'comedian', 'influencer'])->index();
            $table->text('bio');
            $table->string('avatar_path')->nullable();
            $table->string('preview_video_url')->nullable();
            $table->decimal('participation_fee_etb', 12, 2)->default(0);
            $table->decimal('participation_fee_usd', 10, 2)->default(0);
            $table->json('available_services');
            $table->boolean('is_available')->default(true)->index();
            $table->boolean('is_featured')->default(false)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('artists');
    }
};
