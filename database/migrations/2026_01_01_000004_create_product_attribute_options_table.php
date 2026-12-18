<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_attribute_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_attribute_id')->constrained()->cascadeOnDelete();
            $table->string('label');
            $table->decimal('extra_price_etb', 10, 2)->default(0);
            $table->decimal('extra_price_usd', 10, 2)->default(0);
            $table->timestamps();
            $table->unique(['product_attribute_id', 'label'], 'attribute_option_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_attribute_options');
    }
};
