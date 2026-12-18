<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('checkout_key')->nullable()->after('order_number');
            $table->string('checkout_hash', 64)->nullable()->after('checkout_key');
            $table->timestamp('inventory_committed_at')->nullable()->after('checkout_hash');
            $table->timestamp('inventory_restocked_at')->nullable()->after('inventory_committed_at');
            $table->string('artist_service')->nullable()->after('artist_booking_status');
        });
        Schema::table('orders', function (Blueprint $table) {
            $table->unique('checkout_key');
        });

        Schema::create('payment_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('tx_ref')->unique();
            $table->string('chapa_reference')->nullable()->unique();
            $table->decimal('amount', 12, 2);
            $table->enum('currency', ['ETB', 'USD'])->index();
            $table->string('status')->default('pending')->index();
            $table->text('checkout_url')->nullable();
            $table->string('mode')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->index(['order_id', 'status'], 'payment_order_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_transactions');
        Schema::table('orders', function (Blueprint $table) {
            $table->dropUnique(['checkout_key']);
            $table->dropColumn(['checkout_key', 'checkout_hash', 'inventory_committed_at', 'inventory_restocked_at', 'artist_service']);
        });
    }
};
