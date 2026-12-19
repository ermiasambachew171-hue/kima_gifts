<?php

namespace Tests\Feature;

use App\Enums\ArtistBookingStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Artist;
use App\Models\Category;
use App\Models\Order;
use App\Models\PackageAddon;
use App\Models\Product;
use App\Models\SurprisePackage;
use App\Services\OrderPricing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StorefrontOrderJourneyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('services.chapa.secret_key', 'secret-key');
        config()->set('services.chapa.webhook_secret', 'webhook-secret');
        config()->set('services.chapa.base_url', 'https://api.chapa.co');
        config()->set('services.chapa.mode', 'test');
        config()->set('services.chapa.callback_url', null);
        Http::preventStrayRequests();
    }

    public function test_currency_endpoint_persists_the_session_currency(): void
    {
        $this->postJson('/api/v1/currency', ['currency' => 'USD'])
            ->assertOk()->assertJson(['currency' => 'USD'])->assertSessionHas('currency', 'USD');
    }

    public function test_calculation_endpoint_returns_server_side_itemized_totals(): void
    {
        $package = $this->createPackage();

        $this->postJson('/api/v1/cart/calculate', [
            'currency' => 'ETB', 'items' => [], 'package_slug' => $package->slug,
            'addon_ids' => [], 'artist_id' => null,
        ])->assertOk()->assertJson([
            'currency' => 'ETB', 'subtotal' => 0, 'package_fee' => 500,
            'artist_fee' => 0, 'addons_fee' => 0, 'delivery_fee' => 100, 'total' => 600,
        ]);
    }

    public function test_individual_gift_options_quantities_addons_and_stock_are_server_authoritative(): void
    {
        $category = Category::create(['name' => 'Flowers', 'slug' => 'flowers', 'is_active' => true]);
        $product = Product::create([
            'category_id' => $category->id, 'name' => 'Configured Roses', 'slug' => 'configured-roses', 'sku' => 'CONFIGURED-ROSES',
            'short_description' => 'Fresh roses', 'description' => 'Fresh roses',
            'price_etb' => 1000, 'price_usd' => 20, 'stock_quantity' => 5, 'is_active' => true,
        ]);
        $attribute = $product->attributes()->create(['name' => 'Packaging', 'is_required' => true]);
        $gold = $attribute->options()->create(['label' => 'Luxury Gold', 'extra_price_etb' => 150, 'extra_price_usd' => 3]);
        $classic = $attribute->options()->create(['label' => 'Classic Black', 'extra_price_etb' => 0, 'extra_price_usd' => 0]);
        $package = $this->createPackage();
        $addon = PackageAddon::create([
            'name' => 'Handwritten Card', 'description' => 'A handwritten message.',
            'price_etb' => 200, 'price_usd' => 4, 'applicable_tiers' => ['vip'], 'is_active' => true,
        ]);
        $items = [
            ['product_id' => $product->id, 'quantity' => 2, 'options' => [$attribute->id => $gold->id]],
            ['product_id' => $product->id, 'quantity' => 1, 'options' => [$attribute->id => $classic->id]],
        ];

        $quote = $this->postJson('/api/v1/cart/calculate', [
            'currency' => 'ETB', 'items' => $items, 'package_slug' => $package->slug,
            'addon_ids' => [$addon->id], 'artist_id' => null,
        ])->assertOk()->assertJson([
            'subtotal' => 3300, 'package_fee' => 500, 'addons_fee' => 200,
            'delivery_fee' => 100, 'total' => 4100,
        ]);
        $this->assertEquals(1150, $quote->json('items.0.unit_price'));
        $this->assertEquals(2300, $quote->json('items.0.total'));
        $this->assertEquals(1000, $quote->json('items.1.unit_price'));
        $this->assertEquals(1000, $quote->json('items.1.total'));
        $this->assertEquals(200, $quote->json('addons.0.unit_price'));

        Http::fake(['*' => Http::response([
            'status' => 'success',
            'data' => ['checkout_url' => 'https://checkout.chapa.co/test-checkout', 'mode' => 'test'],
        ])]);
        $payload = $this->payload($package);
        $payload['items'] = $items;
        $payload['addon_ids'] = [$addon->id];
        $this->postJson('/api/v1/checkout/chapa/initialize', $payload)
            ->assertCreated()->assertJson(['total' => 4100]);

        $order = Order::query()->sole();
        $this->assertSame(2, $order->items()->count());
        $this->assertSame(1, $order->addons()->count());
        $this->assertEquals(4100, $order->total_amount);
        $this->assertEquals(1150, $order->items()->orderBy('id')->first()->unit_price);
        $this->assertSame([$attribute->id => $gold->id], $order->items()->orderBy('id')->first()->selected_options);
        $this->assertSame('Handwritten Card', $order->addons()->sole()->name);
        $this->assertSame(5, $product->fresh()->stock_quantity);

        $excessItems = [
            ['product_id' => $product->id, 'quantity' => 3, 'options' => [$attribute->id => $gold->id]],
            ['product_id' => $product->id, 'quantity' => 3, 'options' => [$attribute->id => $classic->id]],
        ];
        $this->postJson('/api/v1/cart/calculate', [
            'currency' => 'ETB', 'items' => $excessItems, 'package_slug' => null, 'addon_ids' => [],
        ])->assertUnprocessable()->assertJsonValidationErrors('items.0.quantity');

        $payload['checkout_key'] = (string) Str::uuid();
        $payload['items'] = $excessItems;
        $this->postJson('/api/v1/checkout/chapa/initialize', $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('items.0.quantity');
        $this->assertSame(1, Order::query()->count());
        Http::assertSentCount(1);
    }

    public function test_quote_rejects_missing_or_invalid_gift_options_and_inapplicable_addons(): void
    {
        $category = Category::create(['name' => 'Flowers', 'slug' => 'flowers', 'is_active' => true]);
        $product = Product::create([
            'category_id' => $category->id, 'name' => 'Configured Roses', 'slug' => 'configured-roses', 'sku' => 'CONFIGURED-ROSES',
            'short_description' => 'Fresh roses', 'description' => 'Fresh roses',
            'price_etb' => 1000, 'price_usd' => 20, 'stock_quantity' => 5, 'is_active' => true,
        ]);
        $attribute = $product->attributes()->create(['name' => 'Packaging', 'is_required' => true]);
        $option = $attribute->options()->create(['label' => 'Luxury Gold', 'extra_price_etb' => 150, 'extra_price_usd' => 3]);
        $package = $this->createPackage();
        $addon = PackageAddon::create([
            'name' => 'Standard Only', 'description' => 'Standard package only.',
            'price_etb' => 200, 'price_usd' => 4, 'applicable_tiers' => ['standard'], 'is_active' => true,
        ]);

        foreach ([[], [$attribute->id => 999999], [$attribute->id => $option->id]] as $index => $options) {
            $this->postJson('/api/v1/cart/calculate', [
                'currency' => 'ETB',
                'items' => [['product_id' => $product->id, 'quantity' => 1, 'options' => $options]],
                'package_slug' => $index === 2 ? $package->slug : null,
                'addon_ids' => $index === 2 ? [$addon->id] : [],
            ])->assertUnprocessable()->assertJsonValidationErrors($index === 2 ? 'addon_ids' : 'items.0.options');
        }
        $this->assertDatabaseCount('orders', 0);
        Http::assertNothingSent();
    }

    public function test_checkout_json_endpoint_replays_the_same_order_and_chapa_checkout(): void
    {
        $package = $this->createPackage();
        $payload = $this->payload($package);
        Http::fake(['*' => Http::response([
            'status' => 'success',
            'data' => ['checkout_url' => 'https://checkout.chapa.co/test-checkout', 'mode' => 'test'],
        ])]);

        $first = $this->postJson('/api/v1/checkout/chapa/initialize', $payload);
        $second = $this->postJson('/api/v1/checkout/chapa/initialize', $payload);

        $first->assertCreated()->assertJson([
            'checkout_url' => 'https://checkout.chapa.co/test-checkout', 'payment_status' => 'pending', 'total' => 600,
        ]);
        $second->assertCreated()->assertJson(['checkout_url' => 'https://checkout.chapa.co/test-checkout']);
        $this->assertSame($first->json('order_number'), $second->json('order_number'));
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('payment_transactions', 1);
        Http::assertSentCount(1);
    }

    public function test_checkout_rejects_invalid_phone_numbers_before_creating_an_order_or_contacting_chapa(): void
    {
        $payload = $this->payload($this->createPackage());
        $payload['buyer']['phone'] = '123';
        $payload['recipient']['alternate_phone'] = 'not-a-phone';

        $this->postJson('/api/v1/checkout/chapa/initialize', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['buyer.phone', 'recipient.alternate_phone']);

        $this->assertDatabaseCount('orders', 0);
        Http::assertNothingSent();
    }

    public function test_checkout_rejects_a_currency_that_does_not_match_the_buyer_mode(): void
    {
        $package = $this->createPackage();

        foreach ([['local', 'USD'], ['diaspora', 'ETB']] as [$buyerMode, $currency]) {
            $payload = $this->payload($package);
            $payload['buyer_mode'] = $buyerMode;
            $payload['currency'] = $currency;

            $this->postJson('/api/v1/checkout/chapa/initialize', $payload)
                ->assertUnprocessable()
                ->assertJsonValidationErrors('currency');
        }

        $this->assertDatabaseCount('orders', 0);
        Http::assertNothingSent();
    }

    public function test_diaspora_checkout_uses_usd_prices(): void
    {
        $package = $this->createPackage();
        $payload = $this->payload($package);
        $payload['buyer_mode'] = 'diaspora';
        $payload['currency'] = 'USD';
        $payload['buyer']['country'] = 'United States';
        Http::fake(['*' => Http::response([
            'status' => 'success',
            'data' => ['checkout_url' => 'https://checkout.chapa.co/test-checkout', 'mode' => 'test'],
        ])]);

        $this->postJson('/api/v1/checkout/chapa/initialize', $payload)
            ->assertCreated()
            ->assertJson(['currency' => 'USD', 'total' => 12]);

        $this->assertDatabaseHas('orders', [
            'buyer_mode' => 'diaspora', 'currency' => 'USD',
            'package_fee' => 10, 'delivery_fee' => 2, 'total_amount' => 12,
        ]);
    }

    public function test_tracking_requires_valid_credentials_and_omits_private_delivery_fields(): void
    {
        $order = $this->createOrder();

        $this->getJson('/api/v1/orders/track?'.http_build_query([
            'order_number' => $order->order_number, 'email' => 'wrong@example.com',
        ]))->assertUnprocessable();

        $this->getJson('/api/v1/orders/track?'.http_build_query([
            'order_number' => $order->order_number, 'phone' => '+251 911 000 000',
        ]))->assertOk()
            ->assertJsonPath('order.orderNumber', $order->order_number)
            ->assertJsonPath('order.paymentStatus', 'paid')
            ->assertJsonMissingPath('order.address')
            ->assertJsonMissingPath('order.recipientName')
            ->assertJsonMissingPath('order.recipientPhone')
            ->assertJsonMissingPath('order.giftMessage')
            ->assertJsonMissingPath('order.cost_gift_procurement')
            ->assertJsonMissingPath('order.history.0.internal_note');
    }

    public function test_tracking_proof_media_uses_authorized_expiring_private_urls(): void
    {
        Storage::fake('local');
        $order = $this->createOrder(OrderStatus::Completed);
        $paths = ['proof/photo.webp', 'proof/reaction.mp4', 'proof/movie.mov'];
        foreach ($paths as $index => $path) {
            Storage::disk('local')->put($path, 'private-media-'.$index);
        }
        $order->update(['proof_media_paths' => $paths]);
        $query = http_build_query(['order_number' => $order->order_number, 'email' => $order->buyer_email]);

        $this->getJson('/api/v1/orders/track?'.http_build_query([
            'order_number' => $order->order_number, 'email' => 'wrong@example.com',
        ]))->assertUnprocessable();

        $response = $this->getJson('/api/v1/orders/track?'.$query);
        $response->assertOk()
            ->assertJsonPath('order.proofMedia.0.type', 'image')
            ->assertJsonPath('order.proofMedia.1.type', 'video')
            ->assertJsonPath('order.proofMedia.2.type', 'video');
        $media = $response->json('order.proofMedia');
        foreach ($media as $item) {
            $this->assertStringContainsString('/orders/'.$order->id.'/media/proof/', $item['url']);
            $this->assertStringContainsString('signature=', $item['url']);
            $this->assertStringNotContainsString('/storage/proof/', $item['url']);
        }

        $download = $this->get($media[0]['url'])->assertOk()
            ->assertHeader('Content-Type', 'image/webp')
            ->assertStreamedContent('private-media-0');
        $cacheControl = $download->baseResponse->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $cacheControl);
        $this->assertStringContainsString('max-age=3600', $cacheControl);
        $this->get('/orders/'.$order->id.'/media/proof/photo.webp')->assertForbidden();
        $this->get('/storage/proof/photo.webp')->assertForbidden();

        $tampered = str_replace('proof/photo.webp', 'proof/reaction.mp4', $media[0]['url']);
        $this->assertNotSame($media[0]['url'], $tampered);
        $this->get($tampered)->assertForbidden();

        Storage::disk('local')->put('proof/not-owned.webp', 'not-owned');
        $notOwned = URL::temporarySignedRoute('orders.proof-media', now()->addHour(), [
            'order' => $order->id, 'path' => 'proof/not-owned.webp',
        ]);
        $this->get($notOwned)->assertNotFound();

        $this->travel(61)->minutes();
        $this->get($media[0]['url'])->assertForbidden();
    }

    public function test_completed_order_feedback_requires_access_and_persists_detailed_ratings(): void
    {
        $order = $this->createOrder(OrderStatus::Completed);

        $this->postJson("/api/v1/orders/{$order->order_number}/feedback", [
            'email' => 'wrong@example.com', 'overall_rating' => 5,
        ])->assertUnprocessable();

        $this->postJson("/api/v1/orders/{$order->order_number}/feedback", [
            'phone' => $order->buyer_phone,
            'product_quality_rating' => 4,
            'gift_presentation_rating' => 5,
            'delivery_service_rating' => 4,
            'surprise_experience_rating' => 5,
            'overall_rating' => 5,
            'comment' => 'A wonderful surprise.',
        ])->assertOk()->assertJson(['order_number' => $order->order_number]);

        $this->assertDatabaseHas('customer_feedbacks', [
            'order_id' => $order->id,
            'product_quality_rating' => 4,
            'gift_presentation_rating' => 5,
            'delivery_service_rating' => 4,
            'surprise_experience_rating' => 5,
            'overall_rating' => 5,
        ]);
    }

    public function test_feedback_is_rejected_before_completion(): void
    {
        $order = $this->createOrder(OrderStatus::OrderReceived, PaymentStatus::Pending);

        $this->postJson("/api/v1/orders/{$order->order_number}/feedback", [
            'email' => $order->buyer_email, 'rating' => 5,
        ])->assertUnprocessable();

        $this->assertDatabaseCount('customer_feedbacks', 0);
    }

    public function test_artist_quote_requires_a_valid_offered_service(): void
    {
        $package = $this->createPackage(true);
        $artist = Artist::create([
            'name' => 'Test Artist', 'slug' => 'test-artist', 'role_type' => 'musician',
            'bio' => 'Test biography', 'participation_fee_etb' => 200, 'participation_fee_usd' => 4,
            'available_services' => ['Live Song Performance'], 'is_available' => true, 'is_featured' => false,
        ]);

        foreach ([null, 'Unoffered Service'] as $service) {
            $this->postJson('/api/v1/cart/calculate', [
                'currency' => 'ETB', 'items' => [], 'package_slug' => $package->slug,
                'addon_ids' => [], 'artist_id' => $artist->id, 'artist_service' => $service,
                'delivery' => ['date' => now()->addDay()->toDateString()],
            ])->assertUnprocessable()->assertJsonValidationErrors('artist_service');
        }

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_artist_booking_is_persistent_and_prevents_a_second_order_for_the_same_date(): void
    {
        $package = $this->createPackage(true);
        $artist = Artist::create([
            'name' => 'Test Artist', 'slug' => 'test-artist', 'role_type' => 'musician',
            'bio' => 'Test biography', 'participation_fee_etb' => 200, 'participation_fee_usd' => 4,
            'available_services' => ['Live Song Performance'], 'is_available' => true, 'is_featured' => false,
        ]);
        $firstPayload = $this->payload($package, $artist);
        $first = app(OrderPricing::class)->place($firstPayload, null);

        $this->assertSame(ArtistBookingStatus::Pending, $first->artist_booking_status);
        $this->assertSame('Live Song Performance', $first->artist_service);

        $secondPayload = $this->payload($package, $artist);
        try {
            app(OrderPricing::class)->place($secondPayload, null);
            $this->fail('A second booking was accepted for the same artist and date.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('artist_id', $exception->errors());
        }

        $this->assertDatabaseCount('orders', 1);
    }

    public function test_artist_page_supplies_active_packages_in_price_order(): void
    {
        $artist = Artist::create([
            'name' => 'Test Artist', 'slug' => 'test-artist', 'role_type' => 'musician',
            'bio' => 'Test biography', 'participation_fee_etb' => 200, 'participation_fee_usd' => 4,
            'available_services' => ['Live Song Performance'], 'is_available' => true, 'is_featured' => false,
        ]);
        foreach ([
            ['Standard Surprise', 'standard-surprise', 'standard', 900, true],
            ['VIP Surprise', 'vip-surprise', 'vip', 500, true],
            ['Hidden VVIP', 'hidden-vvip', 'vvip', 100, false],
        ] as [$name, $slug, $tier, $price, $active]) {
            SurprisePackage::create([
                'name' => $name, 'slug' => $slug, 'tier_level' => $tier,
                'tagline' => 'A thoughtful surprise', 'description' => 'A thoughtful surprise',
                'price_etb' => $price, 'price_usd' => 10, 'included_services' => ['Gift wrapping'],
                'requires_artist' => true, 'is_popular' => false, 'is_active' => $active,
            ]);
        }

        $this->get("/artists/{$artist->slug}")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('ArtistDetail')
            ->where('artist.slug', $artist->slug)
            ->has('packages', 2)
            ->where('packages.0.slug', 'vip-surprise')
            ->where('packages.1.slug', 'standard-surprise'));
    }

    public function test_checkout_supplies_only_the_current_active_product_catalog(): void
    {
        $category = Category::create(['name' => 'Flowers', 'slug' => 'flowers', 'is_active' => true]);
        foreach ([['Current Roses', 'current-roses', true], ['Hidden Roses', 'hidden-roses', false]] as [$name, $slug, $active]) {
            Product::create([
                'category_id' => $category->id, 'name' => $name, 'slug' => $slug, 'sku' => strtoupper($slug),
                'short_description' => 'Fresh roses', 'description' => 'Fresh roses',
                'price_etb' => 1200, 'price_usd' => 20, 'stock_quantity' => 5,
                'is_active' => $active, 'gallery' => ['/images/red-rose-bouquet.jpg'],
            ]);
        }

        $this->get('/checkout')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Checkout')
            ->has('products', 1)
            ->where('products.0.name', 'Current Roses')
            ->where('products.0.stock', 5));
    }

    private function createPackage(bool $requiresArtist = false): SurprisePackage
    {
        return SurprisePackage::create([
            'name' => 'VIP Surprise', 'slug' => 'vip-surprise', 'tier_level' => 'vip',
            'tagline' => 'A thoughtful surprise', 'description' => 'A thoughtful surprise',
            'price_etb' => 500, 'price_usd' => 10, 'included_services' => ['Gift wrapping'],
            'requires_artist' => $requiresArtist, 'is_popular' => false, 'is_active' => true,
        ]);
    }

    /** @return array<string, mixed> */
    private function payload(SurprisePackage $package, ?Artist $artist = null): array
    {
        return [
            'checkout_key' => (string) Str::uuid(),
            'buyer_mode' => 'local', 'currency' => 'ETB',
            'buyer' => ['name' => 'Buyer', 'email' => 'buyer@example.com', 'phone' => '+251911000000', 'country' => 'Ethiopia', 'city' => 'Addis Ababa'],
            'recipient' => ['name' => 'Recipient', 'phone' => '+251922000000', 'save' => false],
            'delivery' => ['city' => 'Addis Ababa', 'sub_city' => 'Bole', 'address' => 'Test Address', 'date' => now()->addDay()->toDateString(), 'time_window' => '10:00 - 12:00'],
            'items' => [], 'package_slug' => $package->slug, 'addon_ids' => [],
            'artist_id' => $artist?->id,
            'artist_service' => $artist ? 'Live Song Performance' : null,
        ];
    }

    private function createOrder(
        OrderStatus $status = OrderStatus::PaymentConfirmed,
        PaymentStatus $paymentStatus = PaymentStatus::Paid,
    ): Order {
        $order = Order::create([
            'order_number' => 'KG-TEST-'.Str::upper(Str::random(8)),
            'buyer_mode' => 'local', 'buyer_name' => 'Test Buyer',
            'buyer_email' => 'buyer@example.com', 'buyer_phone' => '+251911000000', 'buyer_country' => 'Ethiopia',
            'recipient_name' => 'Test Recipient', 'recipient_phone' => '+251922000000',
            'delivery_city' => 'Addis Ababa', 'sub_city' => 'Bole', 'delivery_address' => 'Private address',
            'nearby_landmark' => 'Private landmark', 'greeting_card_message' => 'Private message',
            'delivery_date' => now()->addDay()->toDateString(), 'delivery_time_window' => '10:00 - 12:00',
            'currency' => 'ETB', 'subtotal' => 2400, 'delivery_fee' => 100, 'total_amount' => 2500,
            'payment_status' => $paymentStatus, 'status' => $status,
        ]);
        $order->histories()->create(['status' => $status, 'public_note' => 'Current status.']);

        return $order;
    }
}
