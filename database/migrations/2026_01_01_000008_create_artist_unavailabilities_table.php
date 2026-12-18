<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('artist_unavailabilities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('artist_id')->constrained()->cascadeOnDelete();
            $table->date('unavailable_date');
            $table->string('reason')->nullable();
            $table->timestamps();
            $table->unique(['artist_id', 'unavailable_date'], 'artist_date_unique');
            $table->index('unavailable_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('artist_unavailabilities');
    }
};
