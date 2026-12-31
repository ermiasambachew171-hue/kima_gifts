<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chapa_webhook_calls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('payment_transaction_id')->nullable()->constrained()->nullOnDelete();
            // Authenticated raw-body deliveries are deduplicated by this key.
            // Invalid attempts deliberately use NULL so they cannot block a
            // later authentic delivery of the same bytes.
            $table->char('delivery_key', 64)->nullable()->unique();
            $table->char('payload_hash', 64)->index();
            $table->unsignedInteger('delivery_count')->default(1);
            $table->unsignedInteger('reverification_count')->default(0);
            $table->boolean('signature_valid')->default(false)->index();
            $table->string('signature_method', 40)->nullable();
            $table->string('webhook_type', 40)->nullable()->index();
            $table->string('event', 80)->nullable()->index();
            $table->string('provider_status', 40)->nullable()->index();
            $table->string('mode', 20)->nullable()->index();
            $table->string('merchant_reference', 190)->nullable()->index();
            $table->string('chapa_reference', 190)->nullable()->index();
            $table->string('processing_status', 40)->default('received')->index();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->json('request_payload')->nullable();
            $table->json('verification_payload')->nullable();
            $table->json('processed_payload')->nullable();
            $table->json('response_payload')->nullable();
            $table->text('error_message')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('processing_started_at')->nullable();
            // The service always supplies this value. DATETIME avoids MySQL's
            // implicit zero-date default for a non-nullable TIMESTAMP when
            // strict mode / NO_ZERO_DATE is enabled.
            $table->dateTime('first_received_at');
            $table->timestamp('last_received_at')->nullable();
            $table->timestamp('last_reverified_at')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index(['order_id', 'first_received_at'], 'chapa_webhook_order_received_index');
            $table->index(['processing_status', 'first_received_at'], 'chapa_webhook_status_received_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chapa_webhook_calls');
    }
};
