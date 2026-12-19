<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductAttribute;
use App\Services\OrderPricing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class OrderPricingTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    private ProductAttribute $attribute;

    protected function setUp(): void
    {
        parent::setUp();
        $category = Category::create(['name' => 'Flowers', 'slug' => 'flowers', 'is_active' => true]);
        $this->product = Product::create([
            'category_id' => $category->id,
            'name' => 'Test Roses', 'slug' => 'test-roses', 'sku' => 'TEST-ROSES',
            'short_description' => 'Test gift', 'description' => 'Test gift',
            'price_etb' => 1000, 'price_usd' => 20,
            'procurement_cost_etb' => 400, 'procurement_cost_usd' => 8,
            'stock_quantity' => 10, 'is_active' => true, 'gallery' => ['/images/red-rose-bouquet.jpg'],
        ]);
        $this->attribute = $this->product->attributes()->create(['name' => 'Packaging', 'is_required' => true]);
        $this->attribute->options()->create(['label' => 'Gold', 'extra_price_etb' => 200, 'extra_price_usd' => 4]);
    }

    public function test_order_total_is_recalculated_from_database_prices_and_options(): void
    {
        $option = $this->attribute->options()->first();
        $order = app(OrderPricing::class)->place($this->payload([
            ['product_id' => $this->product->id, 'quantity' => 2, 'options' => [$this->attribute->id => $option->id]],
        ]), null);

        $this->assertSame(2400.0, (float) $order->subtotal);
        $this->assertSame(100.0, (float) $order->delivery_fee);
        $this->assertSame(2500.0, (float) $order->total_amount);
        $this->assertSame(800.0, (float) $order->cost_gift_procurement);
        $this->assertDatabaseHas('order_items', ['order_id' => $order->id, 'unit_price' => 1200, 'total_price' => 2400]);
        $this->assertDatabaseCount('order_status_histories', 1);
    }

    public function test_option_must_belong_to_the_selected_product_attribute(): void
    {
        $otherAttribute = $this->product->attributes()->create(['name' => 'Size', 'is_required' => false]);
        $otherOption = $otherAttribute->options()->create(['label' => 'Large', 'extra_price_etb' => 50, 'extra_price_usd' => 1]);

        $this->expectException(ValidationException::class);
        app(OrderPricing::class)->quote($this->payload([
            ['product_id' => $this->product->id, 'quantity' => 1, 'options' => [$this->attribute->id => $otherOption->id]],
        ]));
    }

    public function test_multiple_configurations_of_one_product_use_one_combined_stock_pool(): void
    {
        $gold = $this->attribute->options()->first();
        $silver = $this->attribute->options()->create(['label' => 'Silver', 'extra_price_etb' => 100, 'extra_price_usd' => 2]);
        $payload = $this->payload([
            ['product_id' => $this->product->id, 'quantity' => 2, 'options' => [$this->attribute->id => $gold->id]],
            ['product_id' => $this->product->id, 'quantity' => 3, 'options' => [$this->attribute->id => $silver->id]],
        ]);

        $this->postJson('/api/v1/cart/calculate', $payload)
            ->assertOk()->assertJson(['subtotal' => 5700, 'delivery_fee' => 100, 'total' => 5800]);

        $order = app(OrderPricing::class)->place($payload, null);

        $this->assertSame(5700.0, (float) $order->subtotal);
        $this->assertSame(5800.0, (float) $order->total_amount);
        $this->assertSame(2, $order->items()->count());
        $this->assertDatabaseHas('order_items', ['order_id' => $order->id, 'quantity' => 2, 'total_price' => 2400]);
        $this->assertDatabaseHas('order_items', ['order_id' => $order->id, 'quantity' => 3, 'total_price' => 3300]);
    }

    public function test_combined_configurations_cannot_exceed_available_stock(): void
    {
        $gold = $this->attribute->options()->first();
        $silver = $this->attribute->options()->create(['label' => 'Silver', 'extra_price_etb' => 100, 'extra_price_usd' => 2]);

        try {
            app(OrderPricing::class)->quote($this->payload([
                ['product_id' => $this->product->id, 'quantity' => 6, 'options' => [$this->attribute->id => $gold->id]],
                ['product_id' => $this->product->id, 'quantity' => 5, 'options' => [$this->attribute->id => $silver->id]],
            ]));
            $this->fail('Eleven units were accepted against stock of ten.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('items.0.quantity', $exception->errors());
        }

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_checkout_key_reuses_only_an_identical_order_payload(): void
    {
        $option = $this->attribute->options()->first();
        $payload = $this->payload([
            ['product_id' => $this->product->id, 'quantity' => 1, 'options' => [$this->attribute->id => $option->id]],
        ]);
        $payload['checkout_key'] = '123e4567-e89b-42d3-a456-426614174000';

        $first = app(OrderPricing::class)->place($payload, null);
        $second = app(OrderPricing::class)->place($payload, null);

        $this->assertTrue($first->is($second));
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('order_items', 1);
        $this->assertDatabaseCount('order_status_histories', 1);

        $payload['items'][0]['quantity'] = 2;
        try {
            app(OrderPricing::class)->place($payload, null);
            $this->fail('A changed payload reused the same checkout key.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('orders', 1);
        }
    }

    /** @return array<string, mixed> */
    private function payload(array $items): array
    {
        return [
            'buyer_mode' => 'local', 'currency' => 'ETB',
            'buyer' => ['name' => 'Buyer', 'email' => 'buyer@example.com', 'phone' => '+251911000000', 'country' => 'Ethiopia', 'city' => 'Addis Ababa'],
            'recipient' => ['name' => 'Recipient', 'phone' => '+251922000000', 'save' => false],
            'delivery' => ['city' => 'Addis Ababa', 'sub_city' => 'Bole', 'address' => 'Test Address', 'date' => now()->addDay()->toDateString(), 'time_window' => '10:00 - 12:00'],
            'items' => $items,
            'addon_ids' => [],
        ];
    }
}
