<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\SurprisePackage;
use App\Models\User;
use App\Services\OrderWorkflow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class OrderWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_paid_order_advances_and_records_public_history(): void
    {
        $order = $this->createOrder(OrderStatus::PaymentConfirmed, PaymentStatus::Paid);

        $history = app(OrderWorkflow::class)->advance($order, 'We have accepted your order.', 'Test transition');

        $this->assertSame(OrderStatus::OrderAccepted, $order->fresh()->status);
        $this->assertSame('We have accepted your order.', $history->public_note);
        $this->assertSame('Test transition', $history->internal_note);
        $this->assertDatabaseCount('order_status_histories', 1);
    }

    public function test_pending_payment_cannot_be_confirmed_by_advancing(): void
    {
        $order = $this->createOrder(OrderStatus::OrderReceived, PaymentStatus::Pending);

        $this->expectException(ValidationException::class);

        try {
            app(OrderWorkflow::class)->advance($order);
        } finally {
            $this->assertSame(OrderStatus::OrderReceived, $order->fresh()->status);
            $this->assertDatabaseCount('order_status_histories', 0);
        }
    }

    private function createOrder(OrderStatus $status, PaymentStatus $paymentStatus): Order
    {
        $buyer = User::factory()->create();
        $package = SurprisePackage::create([
            'name' => 'Standard Surprise',
            'slug' => 'standard-surprise',
            'tier_level' => 'standard',
            'tagline' => 'Thoughtful delivery',
            'description' => 'Thoughtful delivery',
            'price_etb' => 500,
            'price_usd' => 9,
            'included_services' => ['Gift wrapping'],
            'requires_artist' => false,
            'is_popular' => false,
            'is_active' => true,
        ]);

        return Order::create([
            'order_number' => 'KG-TEST-0001',
            'user_id' => $buyer->id,
            'buyer_mode' => 'local',
            'buyer_name' => 'Test Buyer',
            'buyer_email' => 'buyer@example.com',
            'buyer_phone' => '+251911000000',
            'buyer_country' => 'Ethiopia',
            'recipient_name' => 'Test Recipient',
            'recipient_phone' => '+251922000000',
            'delivery_city' => 'Addis Ababa',
            'sub_city' => 'Bole',
            'delivery_date' => now()->addDay()->toDateString(),
            'delivery_time_window' => '10:00 - 12:00',
            'surprise_package_id' => $package->id,
            'artist_booking_status' => 'not_required',
            'currency' => 'ETB',
            'subtotal' => 1000,
            'package_fee' => 500,
            'delivery_fee' => 100,
            'total_amount' => 1600,
            'payment_status' => $paymentStatus,
            'status' => $status,
        ]);
    }
}
