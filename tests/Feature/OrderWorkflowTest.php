<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\InventoryException;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\SurprisePackage;
use App\Models\User;
use App\Services\OrderInventory;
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

    public function test_direct_transition_reloads_current_status_before_using_a_stale_model(): void
    {
        $order = $this->createOrder(OrderStatus::PaymentConfirmed, PaymentStatus::Paid);
        $stale = $order->fresh();
        $order->update(['status' => OrderStatus::OrderAccepted]);

        try {
            app(OrderWorkflow::class)->transition($stale, OrderStatus::OrderAccepted);
            $this->fail('A stale model bypassed the current workflow state.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }

        $this->assertSame(OrderStatus::OrderAccepted, $order->fresh()->status);
        $this->assertDatabaseCount('order_status_histories', 0);
    }

    public function test_inventory_commit_and_restock_use_combined_configuration_quantities(): void
    {
        $order = $this->createOrder(OrderStatus::OrderReceived, PaymentStatus::Pending);
        $category = Category::create(['name' => 'Flowers', 'slug' => 'flowers']);
        $product = Product::create([
            'category_id' => $category->id, 'name' => 'Roses', 'slug' => 'roses', 'sku' => 'ROSES',
            'short_description' => 'Roses', 'description' => 'Roses', 'price_etb' => 1000, 'price_usd' => 20,
            'stock_quantity' => 10, 'is_active' => true,
        ]);
        $first = $order->items()->create([
            'product_id' => $product->id, 'product_name' => 'Roses · Gold', 'quantity' => 6,
            'unit_price' => 1200, 'total_price' => 7200, 'selected_options' => ['packaging' => 'gold'],
        ]);
        $second = $order->items()->create([
            'product_id' => $product->id, 'product_name' => 'Roses · Silver', 'quantity' => 5,
            'unit_price' => 1100, 'total_price' => 5500, 'selected_options' => ['packaging' => 'silver'],
        ]);

        try {
            app(OrderInventory::class)->commit($order);
            $this->fail('Combined configurations exceeded stock without rejection.');
        } catch (InventoryException) {
            $this->assertSame(10, $product->fresh()->stock_quantity);
            $this->assertNull($order->fresh()->inventory_committed_at);
        }

        $first->update(['quantity' => 4]);
        $second->update(['quantity' => 6]);
        app(OrderInventory::class)->commit($order->fresh());
        $this->assertSame(0, $product->fresh()->stock_quantity);
        $this->assertNotNull($order->fresh()->inventory_committed_at);

        app(OrderInventory::class)->restock($order->fresh());
        $this->assertSame(10, $product->fresh()->stock_quantity);
        $this->assertNotNull($order->fresh()->inventory_restocked_at);
    }

    public function test_cancellation_restocks_committed_inventory_only_once(): void
    {
        $order = $this->createOrder(OrderStatus::PaymentConfirmed, PaymentStatus::Paid);
        $category = Category::create(['name' => 'Flowers', 'slug' => 'flowers']);
        $product = Product::create([
            'category_id' => $category->id, 'name' => 'Roses', 'slug' => 'roses', 'sku' => 'ROSES',
            'short_description' => 'Roses', 'description' => 'Roses', 'price_etb' => 1000, 'price_usd' => 20,
            'stock_quantity' => 3, 'is_active' => true,
        ]);
        $order->items()->create([
            'product_id' => $product->id, 'product_name' => $product->name, 'quantity' => 2,
            'unit_price' => 1000, 'total_price' => 2000,
        ]);
        $order->forceFill(['inventory_committed_at' => now()])->save();

        app(OrderWorkflow::class)->transition($order, OrderStatus::Cancelled, null, 'Customer requested cancellation');

        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);
        $this->assertSame(5, $product->fresh()->stock_quantity);
        $this->assertNotNull($order->fresh()->inventory_restocked_at);
        $this->assertDatabaseCount('order_status_histories', 1);

        try {
            app(OrderWorkflow::class)->transition($order->fresh(), OrderStatus::Cancelled);
            $this->fail('A cancelled order was transitioned twice.');
        } catch (ValidationException) {
            $this->assertSame(5, $product->fresh()->stock_quantity);
            $this->assertDatabaseCount('order_status_histories', 1);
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
