<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_number')->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->enum('buyer_mode', ['diaspora', 'local'])->index();
            $table->string('buyer_name');
            $table->string('buyer_email')->index();
            $table->string('buyer_phone', 32);
            $table->string('buyer_country', 80);
            $table->string('recipient_name');
            $table->string('recipient_phone', 32);
            $table->string('delivery_city')->index();
            $table->string('sub_city');
            $table->string('nearby_landmark')->nullable();
            $table->text('delivery_address');
            $table->date('delivery_date')->index();
            $table->string('delivery_time_window');
            $table->foreignId('occasion_id')->constrained()->restrictOnDelete();
            $table->text('greeting_card_message')->nullable();
            $table->text('special_instructions')->nullable();
            $table->foreignId('surprise_package_id')->constrained()->restrictOnDelete();
            $table->foreignId('service_package_id')->constrained('surprise_packages')->restrictOnDelete();
            $table->foreignId('artist_id')->nullable()->constrained()->restrictOnDelete();
            $table->enum('artist_booking_status', ['not_required', 'pending', 'confirmed', 'declined'])->default('not_required')->index();
            $table->foreignId('assigned_staff_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('delivery_person_name')->nullable();
            $table->string('delivery_person_phone', 32)->nullable();
            $table->enum('currency', ['ETB', 'USD'])->index();
            $table->decimal('subtotal', 12, 2)->default(0);
            $table->decimal('package_fee', 12, 2)->default(0);
            $table->decimal('service_fee', 12, 2)->default(0);
            $table->decimal('artist_fee', 12, 2)->default(0);
            $table->decimal('delivery_fee', 12, 2)->default(0);
            $table->decimal('total_amount', 12, 2)->default(0);
            $table->decimal('cost_gift_procurement', 12, 2)->default(0);
            $table->decimal('cost_artist_payout', 12, 2)->default(0);
            $table->decimal('cost_logistics', 12, 2)->default(0);
            $table->decimal('cost_packaging_other', 12, 2)->default(0);
            $table->string('payment_gateway')->default('chapa');
            $table->enum('payment_status', ['pending', 'paid', 'failed', 'refunded'])->default('pending')->index();
            $table->string('chapa_tx_ref')->unique()->nullable();
            $table->string('chapa_reference')->nullable();
            $table->enum('status', ['order_received', 'payment_confirmed', 'order_accepted', 'gift_preparation', 'surprise_arrangement', 'out_for_delivery', 'completed', 'cancelled'])->default('order_received')->index();
            $table->json('proof_media_paths')->nullable();
            $table->timestamps();
            $table->index(['status', 'delivery_date'], 'order_operations_index');
            $table->index(['buyer_email', 'buyer_phone'], 'order_lookup_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
