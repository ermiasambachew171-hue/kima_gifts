<?php

namespace Tests\Feature;

use App\Mail\OrderRequestReceived;
use App\Models\Order;
use App\Models\User;
use App\Services\OrderPricing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Mockery;
use RuntimeException;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CustomerAccountCheckoutTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;

    /** @var array<string, mixed> */
    private array $selection;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('services.chapa.secret_key', 'secret-key');
        config()->set('services.chapa.public_key', 'public-key');
        config()->set('services.chapa.base_url', 'https://api.chapa.co');
        config()->set('services.chapa.mode', 'test');
        config()->set('services.chapa.callback_url', null);
        config()->set('services.chapa.demo_enabled', false);
        Http::preventStrayRequests();

        $this->customer = User::factory()->create([
            'name' => 'Account Buyer',
            'email' => 'buyer@example.com',
            'phone' => '+251911000000',
            'country' => 'Ethiopia',
            'email_verified_at' => null,
            'is_active' => true,
        ]);
        $this->selection = $this->createSelection();
    }

    public function test_guest_cannot_submit_either_checkout_endpoint(): void
    {
        $payload = $this->payload();

        $this->post('/checkout', $payload)->assertRedirect(route('login'));
        $this->postJson('/api/v1/checkout/chapa/initialize', $payload)->assertUnauthorized();

        $this->assertDatabaseCount('orders', 0);
        Http::assertNothingSent();
    }

    public function test_unverified_customer_can_order_immediately_and_the_order_belongs_to_the_account(): void
    {
        Mail::fake();
        Http::fake(['*' => Http::response([
            'status' => 'success',
            'data' => ['checkout_url' => 'https://checkout.chapa.co/test-checkout', 'mode' => 'test'],
        ])]);

        $this->actingAs($this->customer)
            ->postJson('/api/v1/checkout/chapa/initialize', $this->payload())
            ->assertCreated()->assertJson(['payment_status' => 'pending']);

        $order = Order::query()->sole();
        $this->assertSame($this->customer->id, $order->user_id);
        $this->assertSame('Account Buyer', $order->buyer_name);
        $this->assertSame('buyer@example.com', $order->buyer_email);
        $this->assertNull($this->customer->fresh()->email_verified_at);
        Mail::assertSent(OrderRequestReceived::class, 1);
        Mail::assertSent(OrderRequestReceived::class, function (OrderRequestReceived $mail) use ($order): bool {
            $this->assertTrue($mail->hasTo('buyer@example.com'));
            $this->assertSame("Kima order request received: {$order->order_number}", $mail->envelope()->subject);
            $html = $mail->render();
            $this->assertStringContainsString('Kima Gifts', $html);
            $this->assertStringContainsString($order->order_number, $html);
            $this->assertStringContainsString('Complete the secure Chapa payment', $html);

            return true;
        });
    }

    public function test_checkout_rejects_a_buyer_email_outside_the_authenticated_account(): void
    {
        $payload = $this->payload();
        $payload['buyer']['email'] = 'someone-else@example.com';

        $this->actingAs($this->customer)
            ->postJson('/api/v1/checkout/chapa/initialize', $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('buyer.email');

        $this->assertDatabaseCount('orders', 0);
        Http::assertNothingSent();
    }

    public function test_identical_checkout_replay_does_not_duplicate_the_order_request_email(): void
    {
        Mail::fake();
        Http::fake(['*' => Http::response([
            'status' => 'success',
            'data' => ['checkout_url' => 'https://checkout.chapa.co/test-checkout', 'mode' => 'test'],
        ])]);
        $payload = $this->payload();

        $this->actingAs($this->customer)->postJson('/api/v1/checkout/chapa/initialize', $payload)->assertCreated();
        $this->actingAs($this->customer)->postJson('/api/v1/checkout/chapa/initialize', $payload)->assertCreated();

        $this->assertDatabaseCount('orders', 1);
        Mail::assertSent(OrderRequestReceived::class, 1);
        Http::assertSentCount(1);
    }

    public function test_order_request_mail_failure_does_not_roll_back_the_order_or_block_payment(): void
    {
        Mail::shouldReceive('to')->once()->with('buyer@example.com')->andThrow(new RuntimeException('SMTP unavailable'));
        Log::shouldReceive('error')->once()->with(
            'Customer email could not be sent',
            Mockery::on(fn (array $context): bool => ($context['type'] ?? null) === 'order_received'
                && filled($context['order_id'] ?? null)
                && ($context['exception'] ?? null) === 'SMTP unavailable'),
        );
        Http::fake(['*' => Http::response([
            'status' => 'success',
            'data' => ['checkout_url' => 'https://checkout.chapa.co/test-checkout', 'mode' => 'test'],
        ])]);

        $this->actingAs($this->customer)
            ->postJson('/api/v1/checkout/chapa/initialize', $this->payload())
            ->assertCreated();

        $this->assertDatabaseCount('orders', 1);
        Http::assertSentCount(1);
    }

    public function test_order_pricing_enforces_and_canonicalizes_account_identity_outside_the_controller(): void
    {
        $payload = $this->payload();
        $payload['buyer']['name'] = 'Forged Name';
        $payload['buyer']['email'] = 'BUYER@example.com';

        $order = app(OrderPricing::class)->place($payload, $this->customer->id, 'demo');

        $this->assertSame($this->customer->id, $order->user_id);
        $this->assertSame('Account Buyer', $order->buyer_name);
        $this->assertSame('buyer@example.com', $order->buyer_email);

        $this->expectException(ValidationException::class);
        app(OrderPricing::class)->place($this->payload(), 0, 'demo');
    }

    public function test_another_account_cannot_retry_or_verify_an_account_owned_order(): void
    {
        Mail::fake();
        Http::fake(['*' => Http::response([
            'status' => 'success',
            'data' => ['checkout_url' => 'https://checkout.chapa.co/test-checkout', 'mode' => 'test'],
        ])]);
        $this->actingAs($this->customer)->postJson('/api/v1/checkout/chapa/initialize', $this->payload())->assertCreated();
        $order = Order::query()->sole();
        $other = User::factory()->create(['email' => 'other@example.com', 'is_active' => true]);

        $this->actingAs($other)->postJson('/payment/chapa/retry', [
            'order_number' => $order->order_number,
            'email' => $order->buyer_email,
            'phone' => $order->buyer_phone,
        ])->assertUnprocessable()->assertJsonValidationErrors('order_number');
        $this->actingAs($other)->get('/payment/chapa/return?trx_ref='.urlencode((string) $order->chapa_tx_ref))
            ->assertRedirect(route('orders.track'))
            ->assertSessionHas('error');

        $this->assertSame(1, $order->fresh()->paymentTransactions()->count());
        Http::assertSentCount(1);
    }

    /** @return array<string, mixed> */
    private function createSelection(): array
    {
        $product = $this->fixtureProduct([
            'name' => 'Account Roses', 'slug' => 'account-roses',
            'price_etb' => 1200, 'price_usd' => 20,
        ]);
        $bundle = $this->fixturePackage('gift_bundle', null, [
            'name' => 'Account Bundle', 'slug' => 'account-bundle',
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
    private function payload(): array
    {
        return [
            'checkout_key' => (string) Str::uuid(),
            'buyer_mode' => 'local', 'currency' => 'ETB',
            'buyer' => [
                'name' => $this->customer->name,
                'email' => $this->customer->email,
                'phone' => '+251911000000',
                'country' => 'Ethiopia',
                'city' => 'Addis Ababa',
            ],
            'recipient' => ['name' => 'Recipient', 'phone' => '+251922000000', 'save' => false],
            'delivery' => [
                'city' => 'Addis Ababa', 'sub_city' => 'Bole', 'address' => 'Test Address',
                'date' => now()->addDays(2)->toDateString(), 'time_window' => '10:00 - 12:00',
            ],
            'items' => [],
            'checkout_mode' => 'occasion_bundle',
            'package_slug' => $this->selection['bundle']->slug,
            'service_package_slug' => $this->selection['standard']->slug,
            'occasion_slug' => $this->selection['occasion']->slug,
            'artist_id' => null, 'artist_service' => null,
        ];
    }
}
