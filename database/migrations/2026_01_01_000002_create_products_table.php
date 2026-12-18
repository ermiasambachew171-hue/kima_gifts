<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('sku')->unique();
            $table->string('short_description', 500);
            $table->longText('description');
            $table->decimal('price_etb', 12, 2);
            $table->decimal('price_usd', 10, 2);
            $table->decimal('discount_price_etb', 12, 2)->nullable();
            $table->decimal('discount_price_usd', 10, 2)->nullable();
            $table->decimal('procurement_cost_etb', 12, 2)->default(0);
            $table->decimal('procurement_cost_usd', 10, 2)->default(0);
            $table->integer('stock_quantity')->default(0)->index();
            $table->boolean('is_featured')->default(false)->index();
            $table->boolean('is_active')->default(true)->index();
            $table->json('occasions')->nullable();
            $table->json('gallery')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['category_id', 'is_active', 'is_featured'], 'product_catalog_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
