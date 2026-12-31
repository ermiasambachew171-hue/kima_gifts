<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\PaymentException;
use App\Mail\OrderPaymentConfirmed;
use App\Models\Order;
use App\Models\User;
use App\Services\ChapaService;
use App\Services\DemoPaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DemoPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('services.chapa.mode', 'test');
        config()->set('services.chapa.demo_enabled', false);
        config()->set('services.chapa.secret_key', null);
        config()->set('services.chapa.public_key', null);
        Mail::fake();
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create([
            'name' => 'Buyer', 'email' => 'buyer@example.com', 'is_active' => true,
        ]));
    }

    public function test_demo_gate_requires_local_explicit_test_mode_and_no_chapa_credentials(): void
    {
        $demo = app(DemoPaymentService::class);
        $this->enableDemo();
        $this->assertTrue($demo->available());

        $this->app['env'] = 'production';
        $this->assertFalse($demo->available());
        $this->enableDemo();
        config()->set('services.chapa.demo_enabled', false);
        $this->assertFalse($demo->available());
        config()->set('services.chapa.demo_enabled', true);
        config()->set('services.chapa.mode', 'live');
        $this->assertFalse($demo->available());
        config()->set('services.chapa.mode', 'test');
        config()->set('services.chapa.secret_key', 'CHASECK_TEST-credentialed');
        $this->assertFalse($demo->available());
        config()->set('services.chapa.secret_key', null);
        config()->set('services.chapa.public_key', 'CHAPUBK_TEST-credentialed');
        $this->assertFalse($demo->available());
    }

    public function test_demo_checkout_and_outcomes_never_contact_chapa_and_success_is_idempotent(): void
    {
        $this->enableDemo();
        $package = $this->createSelection();
        $payload = $this->payload($package);

        $this->get('/checkout')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Checkout')->where('paymentMode', 'demo'));
        $response = $this->postDemo('/api/v1/checkout/chapa/initialize', $payload);
        $response->assertCreated()->assertJson([
            'payment_mode' => 'demo', 'payment_status' => 'pending', 'total' => 2100,
        ]);
        $order = Order::query()->sole();
        $this->assertSame('demo', $order->payment_gateway);
        $this->assertSame(PaymentStatus::Pending, $order->payment_status);
        $this->assertSame(0, $order->paymentTransactions()->count());
        $this->assertStringContainsString('/checkout/demo/'.$order->id, (string) $response->json('checkout_url'));
        Http::assertNothingSent();

        $this->get(route('payment.demo.show', $order))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('DemoPayment')
            ->where('demoOrder.orderNumber', $order->order_number)
            ->where('demoOrder.giftBundle.name', 'Wedding Bundle')
            ->where('demoOrder.serviceTier.name', 'Standard Surprise'));

        $this->postDemo(route('payment.demo.simulate', $order), ['outcome' => 'failed'])
            ->assertRedirect(route('payment.demo.show', $order))
            ->assertSessionMissing('kima_clear_cart');
        $this->assertSame(PaymentStatus::Failed, $order->fresh()->payment_status);
        $this->assertSame(OrderStatus::OrderReceived, $order->fresh()->status);

        $this->postDemo(route('payment.demo.simulate', $order), ['outcome' => 'success'])
            ->assertRedirect(route('orders.track', ['order' => $order->order_number]))
            ->assertSessionHas('kima_clear_cart', true);
        $paid = $order->fresh();
        $this->assertSame(PaymentStatus::Paid, $paid->payment_status);
        $this->assertSame(OrderStatus::PaymentConfirmed, $paid->status);
        $this->assertStringStartsWith('DEMO-', (string) $paid->payment_reference);
        $this->assertNotNull($paid->paid_at);
        $this->assertSame(3, $paid->histories()->count());

        $this->postDemo(route('payment.demo.simulate', $order), ['outcome' => 'success'])
            ->assertRedirect(route('orders.track', ['order' => $order->order_number]));
        $this->assertSame(3, $order->histories()->count());
        $this->assertSame(1, Order::query()->count());
        Mail::assertNotSent(OrderPaymentConfirmed::class);
        $this->assertNull($order->fresh()->payment_receipt_sent_at);
        Http::assertNothingSent();
    }

    public function test_demo_routes_are_not_available_in_production_or_with_credentials(): void
    {
        $this->enableDemo();
        $order = $this->createDemoOrder();
        $this->app['env'] = 'production';

        $this->get(route('payment.demo.show', $order))->assertNotFound();
        $this->postDemo(route('payment.demo.simulate', $order), ['outcome' => 'success'])->assertNotFound();
        $this->postDemo(route('payment.demo.retry'), ['order_number' => $order->order_number])->assertNotFound();
        $this->get('/checkout')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Checkout')->where('paymentMode', 'chapa'));

        $this->enableDemo();
        config()->set('services.chapa.secret_key', 'CHASECK_TEST-credentialed');
        $this->get(route('payment.demo.show', $order))->assertNotFound();
        $this->postDemo(route('payment.demo.simulate', $order), ['outcome' => 'success'])->assertNotFound();
        $this->assertSame(PaymentStatus::Pending, $order->fresh()->payment_status);
        Http::assertNothingSent();
    }

    public function test_demo_simulation_requires_order_access_and_chapa_rejects_demo_orders(): void
    {
        $this->enableDemo();
        $order = $this->createDemoOrder();

        $this->postDemo(route('payment.demo.simulate', $order), ['outcome' => 'success'])
            ->assertUnprocessable()->assertJsonValidationErrors('order_number');
        $this->assertSame(PaymentStatus::Pending, $order->fresh()->payment_status);

        config()->set('services.chapa.secret_key', 'secret-key');
        try {
            app(ChapaService::class)->initialize($order);
            $this->fail('Chapa accepted a demo order.');
        } catch (PaymentException $exception) {
            $this->assertSame(409, $exception->httpStatus);
        }
        config()->set('services.chapa.secret_key', null);

        $this->postDemo(route('payment.demo.simulate', $order), [
            'outcome' => 'success', 'email' => $order->buyer_email,
        ])->assertRedirect(route('orders.track', ['order' => $order->order_number]));
        $this->assertSame(PaymentStatus::Paid, $order->fresh()->payment_status);
        Http::assertNothingSent();
    }

    public function test_demo_checkout_key_cannot_be_reused_for_real_chapa_checkout(): void
    {
        $this->enableDemo();
        $payload = $this->payload($this->createSelection());
        $this->postDemo('/api/v1/checkout/chapa/initialize', $payload)
            ->assertCreated()->assertJson(['payment_mode' => 'demo']);
        $order = Order::query()->sole();

        $this->app['env'] = 'testing';
        config()->set('services.chapa.demo_enabled', false);
        config()->set('services.chapa.secret_key', 'secret-key');
        $this->postDemo('/api/v1/checkout/chapa/initialize', $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('checkout_key');

        $this->assertSame(1, Order::query()->count());
        $this->assertSame('demo', $order->fresh()->payment_gateway);
        $this->assertSame(PaymentStatus::Pending, $order->fresh()->payment_status);
        $this->assertSame(0, $order->paymentTransactions()->count());
        Http::assertNothingSent();
    }

    public function test_chapa_checkout_key_cannot_be_reused_for_demo_checkout(): void
    {
        config()->set('services.chapa.secret_key', 'secret-key');
        Http::fake(['*' => Http::response([
            'status' => 'success',
            'data' => ['checkout_url' => 'https://checkout.chapa.co/test-checkout', 'mode' => 'test'],
        ])]);
        $payload = $this->payload($this->createSelection());
        $this->postDemo('/api/v1/checkout/chapa/initialize', $payload)
            ->assertCreated()->assertJson(['payment_mode' => 'chapa']);
        $order = Order::query()->sole();

        $this->enableDemo();
        $this->postDemo('/api/v1/checkout/chapa/initialize', $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('checkout_key');

        $this->assertSame(1, Order::query()->count());
        $this->assertSame('chapa', $order->fresh()->payment_gateway);
        $this->assertSame(PaymentStatus::Pending, $order->fresh()->payment_status);
        Http::assertSentCount(1);
    }

    private function postDemo(string $uri, array $data = [])
    {
        return $this->withSession(['_token' => 'demo-test-token'])
            ->postJson($uri, ['_token' => 'demo-test-token', ...$data]);
    }

    private function enableDemo(): void
    {
        // Exercise the local gate without invoking loopback-only Arena URL and
        // cookie normalization in this HTTP feature test.
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10']);
        $this->app['env'] = 'local';
        config()->set('services.chapa.demo_enabled', true);
        config()->set('services.chapa.mode', 'test');
        config()->set('services.chapa.secret_key', null);
        config()->set('services.chapa.public_key', null);
    }

    /** @return array<string, mixed> */
    private function createSelection(): array
    {
        $product = $this->fixtureProduct([
            'name' => 'Wedding Roses', 'slug' => 'wedding-roses',
            'price_etb' => 1200, 'price_usd' => 20,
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
        $occasion = $this->fixtureOccasion(
            ['name' => 'Wedding', 'slug' => 'wedding'],
            [$product->id],
            [$bundle->id],
        );

        return compact('product', 'bundle', 'standard', 'occasion');
    }

    /** @return array<string, mixed> */
    private function payload(array $selection): array
    {
        return [
            'checkout_key' => (string) Str::uuid(),
            'buyer_mode' => 'local', 'currency' => 'ETB',
            'buyer' => ['name' => 'Buyer', 'email' => 'buyer@example.com', 'phone' => '+251911000000', 'country' => 'Ethiopia', 'city' => 'Addis Ababa'],
            'recipient' => ['name' => 'Recipient', 'phone' => '+251922000000', 'save' => false],
            'delivery' => ['city' => 'Addis Ababa', 'sub_city' => 'Bole', 'address' => 'Test Address', 'date' => now()->addDays(2)->toDateString(), 'time_window' => '10:00 - 12:00'],
            'items' => [],
            'checkout_mode' => 'occasion_bundle',
            'package_slug' => $selection['bundle']->slug,
            'service_package_slug' => $selection['standard']->slug,
            'occasion_slug' => $selection['occasion']->slug,
            'artist_id' => null, 'artist_service' => null,
        ];
    }

    private function createDemoOrder(): Order
    {
        $order = $this->fixtureOrder([
            'order_number' => 'KG-DEMO-'.Str::upper(Str::random(8)),
            'buyer_mode' => 'local', 'buyer_name' => 'Test Buyer',
            'buyer_email' => 'buyer@example.com', 'buyer_phone' => '+251911000000', 'buyer_country' => 'Ethiopia',
            'recipient_name' => 'Test Recipient', 'recipient_phone' => '+251922000000',
            'delivery_city' => 'Addis Ababa', 'sub_city' => 'Bole', 'delivery_address' => 'Test address',
            'delivery_date' => now()->addDay()->toDateString(), 'delivery_time_window' => '10:00 - 12:00',
            'currency' => 'ETB', 'subtotal' => 2400, 'delivery_fee' => 100, 'total_amount' => 2500,
            'payment_gateway' => 'demo', 'payment_status' => PaymentStatus::Pending,
            'chapa_tx_ref' => 'demo-'.Str::lower(Str::random(20)), 'status' => OrderStatus::OrderReceived,
        ]);
        $order->histories()->create(['status' => OrderStatus::OrderReceived, 'public_note' => 'Order received.']);

        return $order;
    }
}
