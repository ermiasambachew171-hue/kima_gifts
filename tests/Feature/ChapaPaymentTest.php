<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\PaymentException;
use App\Mail\OrderStatusUpdated;
use App\Models\Category;
use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Models\Product;
use App\Services\ChapaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ChapaPaymentTest extends TestCase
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
        Mail::fake();
        Http::preventStrayRequests();
    }

    public function test_initialization_uses_server_total_and_returns_only_chapa_checkout_url(): void
    {
        $order = $this->createOrder();
        Http::fake(['*' => Http::response([
            'status' => 'success',
            'data' => ['checkout_url' => 'https://checkout.chapa.co/test-checkout', 'mode' => 'test'],
        ])]);

        $url = app(ChapaService::class)->initialize($order);

        $this->assertSame('https://checkout.chapa.co/test-checkout', $url);
        $order->refresh();
        $this->assertDatabaseHas('payment_transactions', [
            'order_id' => $order->id,
            'tx_ref' => $order->chapa_tx_ref,
            'amount' => 2500,
            'currency' => 'ETB',
            'status' => 'initialized',
        ]);
        Http::assertSent(function ($request) use ($order): bool {
            return $request->method() === 'POST'
                && $request->url() === 'https://api.chapa.co/v1/transaction/initialize'
                && $request->header('Authorization')[0] === 'Bearer secret-key'
                && $request['amount'] === '2500.00'
                && $request['currency'] === 'ETB'
                && $request['tx_ref'] === $order->chapa_tx_ref;
        });
    }

    public function test_initialization_reuses_the_same_hosted_checkout_without_creating_another_attempt(): void
    {
        $order = $this->createOrder();
        Http::fake(['*' => Http::response([
            'status' => 'success',
            'data' => ['checkout_url' => 'https://checkout.chapa.co/test-checkout', 'mode' => 'test'],
        ])]);

        $first = app(ChapaService::class)->initialize($order);
        $second = app(ChapaService::class)->initialize($order->fresh());

        $this->assertSame($first, $second);
        $this->assertSame(1, $order->paymentTransactions()->count());
        $this->assertSame($first, $order->paymentTransactions()->first()->checkout_url);
        Http::assertSentCount(1);
    }

    public function test_initialization_rejects_a_non_chapa_redirect(): void
    {
        $order = $this->createOrder();
        Http::fake(['*' => Http::response([
            'status' => 'success',
            'data' => ['checkout_url' => 'https://example.com/phishing'],
        ])]);

        try {
            app(ChapaService::class)->initialize($order);
            $this->fail('A non-Chapa redirect was accepted.');
        } catch (PaymentException $exception) {
            $this->assertSame(502, $exception->httpStatus);
        }

        $this->assertSame('initialization_failed', $order->paymentTransactions()->first()->status);
        $this->assertSame(PaymentStatus::Pending, $order->fresh()->payment_status);
    }

    public function test_initialization_rejects_a_response_from_another_chapa_mode(): void
    {
        $order = $this->createOrder();
        Http::fake(['*' => Http::response([
            'status' => 'success',
            'data' => ['checkout_url' => 'https://checkout.chapa.co/live-checkout', 'mode' => 'live'],
        ])]);

        try {
            app(ChapaService::class)->initialize($order);
            $this->fail('A live-mode response was accepted while test mode was configured.');
        } catch (PaymentException $exception) {
            $this->assertSame(502, $exception->httpStatus);
        }

        $this->assertSame('initialization_failed', $order->paymentTransactions()->first()->status);
        $this->assertSame(PaymentStatus::Pending, $order->fresh()->payment_status);
    }

    public function test_initialized_checkout_is_not_reused_after_the_configured_mode_changes(): void
    {
        $order = $this->createOrder();
        Http::fake(['*' => Http::response([
            'status' => 'success',
            'data' => ['checkout_url' => 'https://checkout.chapa.co/test-checkout', 'mode' => 'test'],
        ])]);
        app(ChapaService::class)->initialize($order);
        config()->set('services.chapa.mode', 'live');

        try {
            app(ChapaService::class)->initialize($order->fresh());
            $this->fail('A test checkout was reused after switching to live mode.');
        } catch (PaymentException $exception) {
            $this->assertSame(409, $exception->httpStatus);
        }

        $this->assertSame(1, $order->paymentTransactions()->count());
        Http::assertSentCount(1);
    }

    public function test_verified_payment_is_idempotent_and_advances_only_once(): void
    {
        [$order, $transaction] = $this->createPaymentAttempt();
        $category = Category::create(['name' => 'Flowers', 'slug' => 'flowers']);
        $product = Product::create([
            'category_id' => $category->id, 'name' => 'Roses', 'slug' => 'roses', 'sku' => 'ROSES',
            'short_description' => 'Roses', 'description' => 'Roses', 'price_etb' => 1200, 'price_usd' => 20,
            'stock_quantity' => 5, 'is_active' => true,
        ]);
        $order->items()->create([
            'product_id' => $product->id, 'product_name' => $product->name, 'quantity' => 2,
            'unit_price' => 1200, 'total_price' => 2400,
        ]);
        Http::fake(['*' => Http::response($this->verification($transaction->tx_ref))]);

        app(ChapaService::class)->verifyAndRecord($transaction->tx_ref);
        app(ChapaService::class)->verifyAndRecord($transaction->tx_ref);

        $order->refresh();
        $transaction->refresh();
        $this->assertSame(PaymentStatus::Paid, $order->payment_status);
        $this->assertSame(OrderStatus::PaymentConfirmed, $order->status);
        $this->assertSame('paid', $transaction->status);
        $this->assertSame('CHAPA-REF-1', $order->chapa_reference);
        $this->assertSame(2, $order->histories()->count());
        $this->assertSame(3, $product->fresh()->stock_quantity);
        $this->assertNotNull($order->inventory_committed_at);
        Http::assertSentCount(1);
        Mail::assertSent(OrderStatusUpdated::class, 1);
    }

    public function test_verification_rejects_a_tampered_amount_without_fulfilling(): void
    {
        [$order, $transaction] = $this->createPaymentAttempt();
        $verification = $this->verification($transaction->tx_ref);
        $verification['data']['amount'] = '1.00';
        Http::fake(['*' => Http::response($verification)]);

        try {
            app(ChapaService::class)->verifyAndRecord($transaction->tx_ref);
            $this->fail('A mismatched amount was accepted.');
        } catch (PaymentException $exception) {
            $this->assertSame(422, $exception->httpStatus);
        }

        $this->assertSame(PaymentStatus::Pending, $order->fresh()->payment_status);
        $this->assertSame(OrderStatus::OrderReceived, $order->fresh()->status);
        $this->assertSame('initialized', $transaction->fresh()->status);
        Mail::assertNothingSent();
    }

    public function test_verified_payment_is_preserved_but_not_fulfilled_when_stock_is_insufficient(): void
    {
        [$order, $transaction] = $this->createPaymentAttempt();
        $category = Category::create(['name' => 'Flowers', 'slug' => 'flowers']);
        $product = Product::create([
            'category_id' => $category->id, 'name' => 'Roses', 'slug' => 'roses', 'sku' => 'ROSES',
            'short_description' => 'Roses', 'description' => 'Roses', 'price_etb' => 1200, 'price_usd' => 20,
            'stock_quantity' => 1, 'is_active' => true,
        ]);
        $order->items()->create([
            'product_id' => $product->id, 'product_name' => $product->name, 'quantity' => 2,
            'unit_price' => 1200, 'total_price' => 2400,
        ]);
        Http::fake(['*' => Http::response($this->verification($transaction->tx_ref))]);

        app(ChapaService::class)->verifyAndRecord($transaction->tx_ref);

        $this->assertSame(PaymentStatus::Paid, $order->fresh()->payment_status);
        $this->assertSame(OrderStatus::OrderReceived, $order->fresh()->status);
        $this->assertSame(1, $product->fresh()->stock_quantity);
        $this->assertNull($order->fresh()->inventory_committed_at);
        Mail::assertNothingSent();
    }

    public function test_webhook_rejects_an_invalid_signature_before_http_verification(): void
    {
        [$order, $transaction] = $this->createPaymentAttempt();
        Http::fake();
        $json = json_encode(['event' => 'charge.success', 'tx_ref' => $transaction->tx_ref], JSON_THROW_ON_ERROR);

        $response = $this->call('POST', '/webhooks/chapa', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_CHAPA_SIGNATURE' => 'invalid',
        ], $json);

        $response->assertUnauthorized();
        Http::assertNothingSent();
        $this->assertSame(PaymentStatus::Pending, $order->fresh()->payment_status);
    }

    public function test_valid_raw_payload_signature_is_accepted_and_then_verified(): void
    {
        [$order, $transaction] = $this->createPaymentAttempt();
        Http::fake(['*' => Http::response($this->verification($transaction->tx_ref))]);
        $json = json_encode(['event' => 'charge.success', 'tx_ref' => $transaction->tx_ref], JSON_THROW_ON_ERROR);
        $signature = hash_hmac('sha256', $json, 'webhook-secret');

        $response = $this->call('POST', '/webhooks/chapa', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_CHAPA_SIGNATURE' => $signature,
        ], $json);

        $response->assertOk()->assertJson(['received' => true, 'status' => 'paid']);
        $this->assertSame(PaymentStatus::Paid, $order->fresh()->payment_status);
        Http::assertSentCount(1);
    }

    public function test_refund_event_is_not_ignored_as_a_duplicate_success(): void
    {
        [$order, $transaction] = $this->createPaymentAttempt();
        $order->forceFill([
            'payment_status' => PaymentStatus::Paid,
            'status' => OrderStatus::PaymentConfirmed,
            'chapa_reference' => 'CHAPA-REF-1',
        ])->save();
        $transaction->update(['status' => 'paid', 'chapa_reference' => 'CHAPA-REF-1', 'paid_at' => now()]);
        Http::fake(['*' => Http::response($this->verification($transaction->tx_ref))]);

        app(ChapaService::class)->verifyAndRecord($transaction->tx_ref, 'charge.refunded');

        $this->assertSame(PaymentStatus::Refunded, $order->fresh()->payment_status);
        $this->assertSame(OrderStatus::PaymentConfirmed, $order->fresh()->status);
        $this->assertSame('refunded', $transaction->fresh()->status);
    }

    public function test_refund_of_an_older_attempt_does_not_refund_a_newer_paid_attempt(): void
    {
        [$order, $older] = $this->createPaymentAttempt();
        $older->update(['status' => 'paid', 'chapa_reference' => 'CHAPA-OLD', 'paid_at' => now()]);
        $newer = $order->paymentTransactions()->create([
            'tx_ref' => 'kima-test-transaction-newer', 'amount' => 2500, 'currency' => 'ETB',
            'status' => 'paid', 'chapa_reference' => 'CHAPA-NEW', 'mode' => 'test', 'paid_at' => now(),
        ]);
        $order->forceFill([
            'payment_status' => PaymentStatus::Paid,
            'status' => OrderStatus::PaymentConfirmed,
            'chapa_tx_ref' => $newer->tx_ref,
            'chapa_reference' => 'CHAPA-NEW',
            'inventory_committed_at' => now(),
        ])->save();
        Http::fake(['*' => Http::response($this->verification($older->tx_ref))]);

        app(ChapaService::class)->verifyAndRecord($older->tx_ref, 'charge.refunded');

        $this->assertSame('refunded', $older->fresh()->status);
        $this->assertSame('paid', $newer->fresh()->status);
        $this->assertSame(PaymentStatus::Paid, $order->fresh()->payment_status);
        $this->assertSame($newer->tx_ref, $order->fresh()->chapa_tx_ref);
        $this->assertNull($order->fresh()->inventory_restocked_at);
    }

    public function test_late_success_on_an_older_attempt_does_not_replace_the_current_payment_reference(): void
    {
        [$order, $older] = $this->createPaymentAttempt();
        $newer = $order->paymentTransactions()->create([
            'tx_ref' => 'kima-test-transaction-newer', 'amount' => 2500, 'currency' => 'ETB',
            'status' => 'paid', 'chapa_reference' => 'CHAPA-NEW', 'mode' => 'test', 'paid_at' => now(),
        ]);
        $order->forceFill([
            'payment_status' => PaymentStatus::Paid,
            'status' => OrderStatus::PaymentConfirmed,
            'chapa_tx_ref' => $newer->tx_ref,
            'chapa_reference' => 'CHAPA-NEW',
            'inventory_committed_at' => now(),
        ])->save();
        $verification = $this->verification($older->tx_ref);
        $verification['data']['reference'] = 'CHAPA-OLD-LATE';
        Http::fake(['*' => Http::response($verification)]);

        app(ChapaService::class)->verifyAndRecord($older->tx_ref);

        $this->assertSame('paid', $older->fresh()->status);
        $this->assertSame('CHAPA-OLD-LATE', $older->fresh()->chapa_reference);
        $this->assertSame(PaymentStatus::Paid, $order->fresh()->payment_status);
        $this->assertSame($newer->tx_ref, $order->fresh()->chapa_tx_ref);
        $this->assertSame('CHAPA-NEW', $order->fresh()->chapa_reference);
        $this->assertSame(OrderStatus::PaymentConfirmed, $order->fresh()->status);
    }

    public function test_verification_rejects_a_tampered_currency(): void
    {
        $this->assertVerificationMismatch('currency', 'USD');
    }

    public function test_verification_rejects_a_tampered_mode(): void
    {
        $this->assertVerificationMismatch('mode', 'live');
    }

    private function assertVerificationMismatch(string $field, string $value): void
    {
        [$order, $transaction] = $this->createPaymentAttempt();
        $verification = $this->verification($transaction->tx_ref);
        $verification['data'][$field] = $value;
        Http::fake(['*' => Http::response($verification)]);

        try {
            app(ChapaService::class)->verifyAndRecord($transaction->tx_ref);
            $this->fail("A mismatched {$field} was accepted.");
        } catch (PaymentException $exception) {
            $this->assertSame(422, $exception->httpStatus);
        }

        $this->assertSame(PaymentStatus::Pending, $order->fresh()->payment_status);
        $this->assertSame(OrderStatus::OrderReceived, $order->fresh()->status);
        $this->assertSame('initialized', $transaction->fresh()->status);
    }

    public function test_valid_chapa_secret_signature_is_accepted_and_then_verified(): void
    {
        [$order, $transaction] = $this->createPaymentAttempt();
        Http::fake(['*' => Http::response($this->verification($transaction->tx_ref))]);
        $json = json_encode(['event' => 'charge.success', 'tx_ref' => $transaction->tx_ref], JSON_THROW_ON_ERROR);
        $signature = hash_hmac('sha256', 'webhook-secret', 'webhook-secret');

        $response = $this->call('POST', '/webhooks/chapa', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_CHAPA_SIGNATURE' => $signature,
        ], $json);

        $response->assertOk()->assertJson(['received' => true, 'status' => 'paid']);
        $this->assertSame(PaymentStatus::Paid, $order->fresh()->payment_status);
        Http::assertSentCount(1);
    }

    public function test_fast_return_preserves_order_context_and_can_be_rechecked_without_marking_paid_early(): void
    {
        [$order, $transaction] = $this->createPaymentAttempt();
        Http::fake(['*' => Http::sequence()
            ->push(['status' => 'error', 'message' => 'Transaction not found'], 404)
            ->push($this->verification($transaction->tx_ref))]);

        $this->withSession(['kima_order_access' => $order->id])
            ->get('/payment/chapa/return?trx_ref='.rawurlencode($transaction->tx_ref))
            ->assertRedirect(route('orders.track', ['order' => $order->order_number, 'payment_check' => 1]));

        $this->assertSame(PaymentStatus::Pending, $order->fresh()->payment_status);
        $this->assertSame('initialized', $transaction->fresh()->status);

        $this->withSession(['kima_order_access' => $order->id])
            ->postJson('/payment/chapa/verify', ['order_number' => $order->order_number])
            ->assertOk()->assertJson(['paid' => true, 'status' => 'paid', 'orderStatus' => 'payment_confirmed']);

        $this->assertSame(PaymentStatus::Paid, $order->fresh()->payment_status);
        $this->assertSame('CHAPA-REF-1', $order->fresh()->payment_reference);
    }

    public function test_pending_verification_endpoint_returns_retryable_status_without_fulfilling(): void
    {
        [$order, $transaction] = $this->createPaymentAttempt();
        Http::fake(['*' => Http::response(['status' => 'error', 'message' => 'Transaction is processing'], 409)]);

        $this->withSession(['kima_order_access' => $order->id])
            ->postJson('/payment/chapa/verify', ['order_number' => $order->order_number])
            ->assertStatus(202)->assertJson(['status' => 'pending', 'paid' => false]);

        $this->assertSame(PaymentStatus::Pending, $order->fresh()->payment_status);
        $this->assertSame(OrderStatus::OrderReceived, $order->fresh()->status);
        $this->assertSame('initialized', $transaction->fresh()->status);
    }

    public function test_fast_return_does_not_grant_order_access_without_an_authorized_session(): void
    {
        [$order, $transaction] = $this->createPaymentAttempt();
        Http::fake(['*' => Http::response(['status' => 'error', 'message' => 'Transaction not found'], 404)]);

        $this->get('/payment/chapa/return?trx_ref='.rawurlencode($transaction->tx_ref))
            ->assertRedirect(route('orders.track'))
            ->assertSessionMissing('kima_order_access');

        $this->assertSame(PaymentStatus::Pending, $order->fresh()->payment_status);
    }

    public function test_successful_fast_return_verifies_payment_without_granting_access_to_an_unauthorized_session(): void
    {
        [$order, $transaction] = $this->createPaymentAttempt();
        Http::fake(['*' => Http::response($this->verification($transaction->tx_ref))]);

        $this->get('/payment/chapa/return?trx_ref='.rawurlencode($transaction->tx_ref))
            ->assertRedirect(route('orders.track'))
            ->assertSessionMissing('kima_order_access')
            ->assertSessionMissing('kima_clear_cart');

        $this->assertSame(PaymentStatus::Paid, $order->fresh()->payment_status);
        $this->assertSame(OrderStatus::PaymentConfirmed, $order->fresh()->status);
    }

    public function test_successful_fast_return_preserves_context_for_an_authorized_session(): void
    {
        [$order, $transaction] = $this->createPaymentAttempt();
        Http::fake(['*' => Http::response($this->verification($transaction->tx_ref))]);

        $this->withSession(['kima_order_access' => $order->id])
            ->get('/payment/chapa/return?trx_ref='.rawurlencode($transaction->tx_ref))
            ->assertRedirect(route('orders.track', ['order' => $order->order_number]))
            ->assertSessionHas('kima_order_access', $order->id)
            ->assertSessionHas('kima_clear_cart', true);

        $this->assertSame(PaymentStatus::Paid, $order->fresh()->payment_status);
    }

    public function test_unexplained_chapa_conflict_is_not_misreported_as_still_processing(): void
    {
        [$order, $transaction] = $this->createPaymentAttempt();
        Http::fake(['*' => Http::response(['status' => 'error', 'message' => 'Transaction was cancelled'], 409)]);

        $this->withSession(['kima_order_access' => $order->id])
            ->postJson('/payment/chapa/verify', ['order_number' => $order->order_number])
            ->assertUnprocessable()->assertJson(['received' => false]);

        $this->assertSame(PaymentStatus::Pending, $order->fresh()->payment_status);
        $this->assertSame('initialized', $transaction->fresh()->status);
    }

    public function test_verification_endpoint_rejects_invalid_access_before_contacting_chapa(): void
    {
        [$order] = $this->createPaymentAttempt();
        Http::fake();

        $this->postJson('/payment/chapa/verify', [
            'order_number' => $order->order_number, 'email' => 'wrong@example.com',
        ])->assertUnprocessable()->assertJsonValidationErrors('order_number');

        Http::assertNothingSent();
        $this->assertSame(PaymentStatus::Pending, $order->fresh()->payment_status);
    }

    public function test_fast_return_with_mismatched_verification_fails_closed_with_order_support_context(): void
    {
        [$order, $transaction] = $this->createPaymentAttempt();
        $verification = $this->verification($transaction->tx_ref);
        $verification['data']['amount'] = '1.00';
        Http::fake(['*' => Http::response($verification)]);

        $this->withSession(['kima_order_access' => $order->id])
            ->get('/payment/chapa/return?trx_ref='.rawurlencode($transaction->tx_ref))
            ->assertRedirect(route('orders.track', ['order' => $order->order_number]));

        $this->assertSame(PaymentStatus::Pending, $order->fresh()->payment_status);
        $this->assertSame(OrderStatus::OrderReceived, $order->fresh()->status);
        $this->assertSame('initialized', $transaction->fresh()->status);
    }

    /** @return array{0: Order, 1: PaymentTransaction} */
    private function createPaymentAttempt(): array
    {
        $order = $this->createOrder();
        $transaction = $order->paymentTransactions()->create([
            'tx_ref' => 'kima-test-transaction',
            'amount' => 2500,
            'currency' => 'ETB',
            'status' => 'initialized',
            'mode' => 'test',
        ]);
        $order->update(['chapa_tx_ref' => $transaction->tx_ref]);

        return [$order, $transaction];
    }

    private function createOrder(): Order
    {
        $order = $this->fixtureOrder([
            'order_number' => 'KG-TEST-'.fake()->unique()->numerify('######'),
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
            'currency' => 'ETB',
            'subtotal' => 2400,
            'delivery_fee' => 100,
            'total_amount' => 2500,
            'payment_status' => PaymentStatus::Pending,
            'status' => OrderStatus::OrderReceived,
        ]);
        $order->histories()->create(['status' => OrderStatus::OrderReceived, 'public_note' => 'Order received.']);

        return $order;
    }

    /** @return array<string, mixed> */
    private function verification(string $txRef): array
    {
        return [
            'status' => 'success',
            'data' => [
                'status' => 'success',
                'amount' => '2500.00',
                'currency' => 'ETB',
                'tx_ref' => $txRef,
                'mode' => 'test',
                'reference' => 'CHAPA-REF-1',
            ],
        ];
    }
}
