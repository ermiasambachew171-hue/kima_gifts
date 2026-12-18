<?php

namespace Tests\Feature;

use App\Enums\ArtistBookingStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Artist;
use App\Models\Order;
use App\Models\SurprisePackage;
use App\Services\OrderPricing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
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
            ->assertJsonMissingPath('order.giftMessage');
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
