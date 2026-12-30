<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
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
        $this->actingAs(User::factory()->create([
            'name' => 'Buyer', 'email' => 'buyer@example.com', 'is_active' => true,
        ]));
    }

    public function test_currency_endpoint_persists_the_session_currency(): void
    {
        $this->postJson('/api/v1/currency', ['currency' => 'USD'])
            ->assertOk()->assertJson(['currency' => 'USD'])->assertSessionHas('currency', 'USD');
    }

    public function test_calculation_endpoint_returns_server_side_itemized_totals(): void
    {
        $selection = $this->selection();
        $this->postJson('/api/v1/cart/calculate', $this->quote($selection))
            ->assertOk()->assertJson([
                'currency' => 'ETB', 'subtotal' => 1200, 'package_fee' => 500,
                'service_fee' => 300, 'artist_fee' => 0, 'delivery_fee' => 100, 'total' => 2100,
                'occasion' => ['slug' => 'wedding', 'name' => 'Wedding'],
                'package' => ['name' => 'Wedding Bundle', 'unit_price' => 500],
                'service_package' => ['name' => 'Standard Surprise', 'unit_price' => 300],
                'artist' => null,
            ])->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.product_id', $selection['product']->id)
            ->assertJsonPath('items.0.locked', true);
    }

    public function test_checkout_rejects_invalid_phone_numbers_before_creating_an_order_or_contacting_chapa(): void
    {
        $payload = $this->payload($this->selection());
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
        $selection = $this->selection();
        foreach ([['local', 'USD'], ['diaspora', 'ETB']] as [$buyerMode, $currency]) {
            $payload = $this->payload($selection);
            $payload['buyer_mode'] = $buyerMode;
            $payload['currency'] = $currency;
            $this->postJson('/api/v1/checkout/chapa/initialize', $payload)
                ->assertUnprocessable()->assertJsonValidationErrors('currency');
        }
        $this->assertDatabaseCount('orders', 0);
        Http::assertNothingSent();
    }

    public function test_diaspora_checkout_uses_usd_prices(): void
    {
        $payload = $this->payload($this->selection());
        $payload['buyer_mode'] = 'diaspora';
        $payload['currency'] = 'USD';
        $payload['buyer']['country'] = 'United States';
        Http::fake(['*' => Http::response([
            'status' => 'success',
            'data' => ['checkout_url' => 'https://checkout.chapa.co/test-checkout', 'mode' => 'test'],
        ])]);

        $this->postJson('/api/v1/checkout/chapa/initialize', $payload)
            ->assertCreated()->assertJson(['currency' => 'USD', 'total' => 37]);
        $this->assertDatabaseHas('orders', [
            'buyer_mode' => 'diaspora', 'currency' => 'USD',
            'package_fee' => 10, 'service_fee' => 5, 'delivery_fee' => 2, 'total_amount' => 37,
        ]);
    }

    public function test_checkout_json_endpoint_replays_only_the_identical_order(): void
    {
        $payload = $this->payload($this->selection());
        Http::fake(['*' => Http::response([
            'status' => 'success',
            'data' => ['checkout_url' => 'https://checkout.chapa.co/test-checkout', 'mode' => 'test'],
        ])]);

        $first = $this->postJson('/api/v1/checkout/chapa/initialize', $payload);
        $second = $this->postJson('/api/v1/checkout/chapa/initialize', $payload);
        $first->assertCreated()->assertJson([
            'checkout_url' => 'https://checkout.chapa.co/test-checkout', 'payment_status' => 'pending', 'total' => 2100,
        ]);
        $second->assertCreated();
        $this->assertSame($first->json('order_number'), $second->json('order_number'));

        $payload['delivery']['address'] = 'Changed Address';
        $this->postJson('/api/v1/checkout/chapa/initialize', $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('checkout_key');
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('payment_transactions', 1);
        Http::assertSentCount(1);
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
            ->assertJsonPath('order.giftBundle', $order->package->name)
            ->assertJsonPath('order.serviceTier', $order->servicePackage->name)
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
            'comment' => 'A wonderful occasion surprise.',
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

    public function test_artist_quote_requires_assignment_availability_and_an_offered_service(): void
    {
        $selection = $this->selection(true);
        foreach ([null, 'Unoffered Service'] as $service) {
            $this->postJson('/api/v1/cart/calculate', $this->quote($selection, true, [
                'artist_service' => $service,
            ]))->assertUnprocessable()->assertJsonValidationErrors('artist_service');
        }

        $unassigned = $this->fixtureArtist(['slug' => 'unassigned-artist']);
        $this->postJson('/api/v1/cart/calculate', $this->quote($selection, true, [
            'artist_id' => $unassigned->id,
        ]))->assertUnprocessable()->assertJsonValidationErrors('artist_id');

        $selection['artist']->update(['is_available' => false]);
        $this->postJson('/api/v1/cart/calculate', $this->quote($selection, true))
            ->assertUnprocessable()->assertJsonValidationErrors('artist_id');
        $selection['artist']->update(['is_available' => true]);

        $this->postJson('/api/v1/cart/calculate', $this->quote($selection, true))
            ->assertOk()->assertJson([
                'subtotal' => 1200, 'package_fee' => 500, 'service_fee' => 2500,
                'artist_fee' => 200, 'delivery_fee' => 100, 'total' => 4500,
            ]);
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_future_date_validation_uses_the_addis_ababa_calendar(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-18T22:30:00Z')->setTimezone(config('app.timezone')));
        try {
            $this->assertSame('Africa/Addis_Ababa', config('app.timezone'));
            $this->assertSame('2026-12-19', now()->toDateString());
            $selection = $this->selection(true);
            $artist = $selection['artist'];

            $this->getJson("/api/v1/artists/{$artist->id}/availability?date=2026-12-19")
                ->assertUnprocessable()->assertJsonValidationErrors('date');
            $this->getJson("/api/v1/artists/{$artist->id}/availability?date=2026-12-20")
                ->assertOk()->assertJson(['date' => '2026-12-20', 'available' => true]);

            $quote = $this->quote($selection, true, ['delivery' => ['date' => '2026-12-19']]);
            $this->postJson('/api/v1/cart/calculate', $quote)
                ->assertUnprocessable()->assertJsonValidationErrors('delivery.date');
            $quote['delivery']['date'] = '2026-12-20';
            $this->postJson('/api/v1/cart/calculate', $quote)->assertOk();
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_artist_page_supplies_only_assigned_active_occasions(): void
    {
        $selection = $this->selection(true);
        $artist = $selection['artist'];
        $this->fixtureOccasion(
            ['name' => 'Inactive', 'slug' => 'inactive', 'is_active' => false],
            packageIds: [$selection['bundle']->id],
            artistIds: [$artist->id],
        );
        $this->fixtureOccasion(['name' => 'Unassigned', 'slug' => 'unassigned']);

        $this->get("/artists/{$artist->slug}")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('ArtistDetail')
            ->where('artist.slug', $artist->slug)
            ->has('occasions', 1)
            ->where('occasions.0.slug', 'wedding')
            ->where('occasions.0.packageCount', 1)
            ->missing('packages'));
    }

    public function test_checkout_supplies_only_the_current_active_product_catalog(): void
    {
        $current = $this->fixtureProduct(['name' => 'Current Roses', 'slug' => 'current-roses', 'stock_quantity' => 5]);
        $this->fixtureProduct(['name' => 'Hidden Roses', 'slug' => 'hidden-roses', 'is_active' => false]);

        $this->get('/checkout')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Checkout')
            ->has('products', 1)
            ->where('products.0.id', $current->id)
            ->where('products.0.name', 'Current Roses')
            ->where('products.0.stock', 5));
    }

    /** @return array<string, mixed> */
    private function selection(bool $withArtist = false): array
    {
        $product = $this->fixtureProduct([
            'name' => 'Wedding Roses', 'slug' => 'wedding-roses',
            'price_etb' => 1200, 'price_usd' => 20, 'stock_quantity' => 10,
        ]);
        $bundle = $this->fixturePackage('gift_bundle', null, [
            'name' => 'Wedding Bundle', 'slug' => 'wedding-bundle',
            'price_etb' => 500, 'price_usd' => 10,
        ]);
        $bundle->items()->create(['product_id' => $product->id, 'quantity' => 1, 'selected_options' => []]);
        $standard = $this->fixturePackage('service_tier', 'standard', [
            'name' => 'Standard Surprise', 'slug' => 'standard-surprise',
            'price_etb' => 300, 'price_usd' => 5,
        ]);
        $vip = $this->fixturePackage('service_tier', 'vip', [
            'name' => 'VIP Surprise', 'slug' => 'vip-surprise',
            'price_etb' => 2500, 'price_usd' => 45,
        ]);
        $artist = $this->fixtureArtist([
            'name' => 'Test Artist', 'slug' => 'test-artist',
            'participation_fee_etb' => 200, 'participation_fee_usd' => 4,
            'available_services' => ['Live Song Performance'],
        ]);
        $occasion = $this->fixtureOccasion(
            ['name' => 'Wedding', 'slug' => 'wedding'],
            [$product->id],
            [$bundle->id],
            [$artist->id],
        );

        return compact('product', 'bundle', 'standard', 'vip', 'artist', 'occasion') + ['withArtist' => $withArtist];
    }

    /** @return array<string, mixed> */
    private function quote(array $selection, bool $withArtist = false, array $overrides = []): array
    {
        return array_replace_recursive([
            'currency' => 'ETB', 'items' => [], 'checkout_mode' => 'occasion_bundle',
            'package_slug' => $selection['bundle']->slug,
            'service_package_slug' => $withArtist ? $selection['vip']->slug : $selection['standard']->slug,
            'occasion_slug' => $selection['occasion']->slug,
            'artist_id' => $withArtist ? $selection['artist']->id : null,
            'artist_service' => $withArtist ? 'Live Song Performance' : null,
            'delivery' => ['date' => now()->addDays(2)->toDateString()],
        ], $overrides);
    }

    /** @return array<string, mixed> */
    private function payload(array $selection, bool $withArtist = false): array
    {
        return array_replace_recursive($this->quote($selection, $withArtist), [
            'checkout_key' => (string) Str::uuid(),
            'buyer_mode' => 'local', 'currency' => 'ETB',
            'buyer' => ['name' => 'Buyer', 'email' => 'buyer@example.com', 'phone' => '+251911000000', 'country' => 'Ethiopia', 'city' => 'Addis Ababa'],
            'recipient' => ['name' => 'Recipient', 'phone' => '+251922000000', 'save' => false],
            'delivery' => [
                'city' => 'Addis Ababa', 'sub_city' => 'Bole', 'address' => 'Test Address',
                'date' => now()->addDays(2)->toDateString(), 'time_window' => '10:00 - 12:00',
            ],
        ]);
    }

    private function createOrder(
        OrderStatus $status = OrderStatus::PaymentConfirmed,
        PaymentStatus $paymentStatus = PaymentStatus::Paid,
    ): Order {
        $order = $this->fixtureOrder([
            'order_number' => 'KG-TEST-'.Str::upper(Str::random(8)),
            'buyer_email' => 'buyer@example.com', 'buyer_phone' => '+251911000000',
            'delivery_address' => 'Private address', 'nearby_landmark' => 'Private landmark',
            'greeting_card_message' => 'Private message',
            'payment_status' => $paymentStatus, 'status' => $status,
        ]);
        $order->histories()->create(['status' => $status, 'public_note' => 'Current status.']);

        return $order;
    }
}
