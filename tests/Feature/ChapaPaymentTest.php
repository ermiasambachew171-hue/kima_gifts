<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\PaymentException;
use App\Filament\Resources\ChapaWebhookCallResource;
use App\Mail\OrderPaymentConfirmed;
use App\Mail\OrderStatusUpdated;
use App\Models\Category;
use App\Models\ChapaWebhookCall;
use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Models\Product;
use App\Models\User;
use App\Services\ChapaService;
use App\Services\CustomerMailer;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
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
        // Browser payment routes require an account. These legacy fixture
        // orders still test explicit credential/session authorization.
        $this->actingAs(User::factory()->create([
            'email' => 'signed-in@example.com', 'is_active' => true,
        ]));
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
        Http::assertSent(function ($request) use ($order): bool {
            $invoices = $request['meta']['invoices'] ?? [];

            return $request['customization']['title'] === "Kima Gifts · {$order->order_number}"
                && str_contains($request['customization']['description'], "Payment of ETB 2,500.00 for order {$order->order_number}")
                && end($invoices) === ['key' => 'Total (ETB)', 'value' => '2,500.00'];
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
        Mail::assertSent(OrderPaymentConfirmed::class, 1);
        Mail::assertNotSent(OrderStatusUpdated::class);
        Mail::assertSent(OrderPaymentConfirmed::class, function (OrderPaymentConfirmed $mail) use ($order): bool {
            $this->assertTrue($mail->hasTo('buyer@example.com'));
            $this->assertSame("Kima payment confirmed: {$order->order_number}", $mail->envelope()->subject);
            $html = $mail->render();
            $this->assertStringContainsString('Kima Gifts', $html);
            $this->assertStringContainsString($order->order_number, $html);
            $this->assertStringContainsString('Payment confirmed', $html);
            $this->assertStringContainsString('Test Buyer', $html);
            $this->assertStringContainsString('Test Recipient', $html);
            $this->assertStringContainsString('Test address', $html);
            $this->assertStringContainsString('2 × Roses', $html);
            $this->assertStringContainsString('ETB 2,500.00', $html);
            $this->assertStringContainsString('CHAPA-REF-1', $html);

            return true;
        });
        $this->assertNotNull($order->fresh()->payment_receipt_sent_at);
    }

    public function test_payment_receipt_contains_complete_private_order_and_itemized_price_snapshot(): void
    {
        $order = $this->createOrder();
        $this->assertFalse(app(CustomerMailer::class)->paymentConfirmed($order));
        Mail::assertNothingSent();

        $category = Category::create(['name' => 'Receipt Flowers', 'slug' => 'receipt-flowers']);
        $product = Product::create([
            'category_id' => $category->id, 'name' => 'Receipt Roses', 'slug' => 'receipt-roses', 'sku' => 'RECEIPT-ROSES',
            'short_description' => 'Roses', 'description' => 'Roses', 'price_etb' => 1200, 'price_usd' => 20,
            'stock_quantity' => 5, 'is_active' => true,
        ]);
        $attribute = $product->attributes()->create(['name' => 'Packaging', 'is_required' => true]);
        $option = $attribute->options()->create(['label' => 'Gold Box', 'extra_price_etb' => 200, 'extra_price_usd' => 4]);
        $order->items()->create([
            'product_id' => $product->id, 'product_name' => $product->name, 'quantity' => 2,
            'unit_price' => 1200, 'total_price' => 2400,
            'selected_options' => [$attribute->id => $option->id],
        ]);
        $artist = $this->fixtureArtist(['name' => 'Receipt Artist', 'available_services' => ['Live Song']]);
        $offer = $artist->serviceOffers()->with('service')->sole();
        $tier = $this->fixturePackage('service_tier', 'vip', ['name' => 'VIP Receipt Tier']);
        $order->update([
            'buyer_city' => 'Addis Ababa',
            'recipient_email' => 'recipient@example.com',
            'recipient_alternate_phone' => '+251933000000',
            'nearby_landmark' => 'Friendship Center',
            'delivery_address' => '24 Receipt Avenue',
            'special_instructions' => 'Call on arrival.',
            'greeting_card_message' => "A receipt gift message.\nSecond line.",
            'is_anonymous' => true,
            'service_package_id' => $tier->id,
            'artist_id' => $artist->id,
            'artist_service_id' => $offer->service->id,
            'artist_service' => $offer->service->name,
            'artist_service_reference' => $offer->service->slug,
            'artist_booking_status' => 'pending',
            'subtotal' => 2400,
            'package_fee' => 500,
            'service_fee' => 700,
            'artist_fee' => 1500,
            'bundle_delivery_fee' => 100,
            'service_delivery_fee' => 250,
            'delivery_fee' => 350,
            'total_amount' => 5450,
            'payment_status' => PaymentStatus::Paid,
            'payment_reference' => 'RECEIPT-REF-123',
            'paid_at' => now(),
        ]);

        $this->assertTrue(app(CustomerMailer::class)->paymentConfirmed($order));

        Mail::assertSent(OrderPaymentConfirmed::class, 1);
        Mail::assertSent(OrderPaymentConfirmed::class, function (OrderPaymentConfirmed $mail) use ($order, $tier): bool {
            $html = $mail->render();
            foreach ([
                'buyer@example.com', '+251911000000', 'Ethiopia', 'Addis Ababa',
                'Test Recipient', 'recipient@example.com', '+251922000000', '+251933000000',
                '24 Receipt Avenue', 'Bole', 'Friendship Center', '10:00 - 12:00', 'Call on arrival.',
                $order->delivery_date->format('M d, Y'), 'A receipt gift message.', 'Second line.', 'Anonymous sender',
                '2 × Receipt Roses', 'Packaging: Gold Box', $order->occasion->name,
                $order->package->name.' fee', $tier->name.' fee', 'Receipt Artist', 'Live Song',
                'Gifts and extras subtotal', 'Bundle delivery', 'Tier delivery / equipment', 'Total paid',
                'ETB 2,400.00', 'ETB 500.00', 'ETB 700.00', 'ETB 1,500.00',
                'ETB 100.00', 'ETB 250.00', 'ETB 5,450.00', 'RECEIPT-REF-123', 'Chapa', 'Paid at:',
                'Current order status:', 'Order Received',
            ] as $expected) {
                $this->assertStringContainsString($expected, $html);
            }

            return true;
        });
        $this->assertNotNull($order->fresh()->payment_receipt_sent_at);
    }

    public function test_receipt_mail_failure_does_not_undo_payment_and_replay_retries_the_receipt(): void
    {
        [$order, $transaction] = $this->createPaymentAttempt();
        Http::fake(['*' => Http::response($this->verification($transaction->tx_ref))]);
        $failedSend = \Mockery::mock();
        $failedSend->shouldReceive('send')->once()->andThrow(new RuntimeException('SMTP unavailable'));
        $successfulSend = \Mockery::mock();
        $successfulSend->shouldReceive('send')->once()->with(\Mockery::type(OrderPaymentConfirmed::class));
        Mail::shouldReceive('to')->twice()->with('buyer@example.com')->andReturn($failedSend, $successfulSend);
        Log::shouldReceive('error')->once()->with(
            'Customer email could not be sent',
            \Mockery::on(fn (array $context): bool => ($context['type'] ?? null) === 'payment_confirmed'
                && ($context['order_id'] ?? null) === $order->id
                && ($context['exception'] ?? null) === 'SMTP unavailable'),
        );

        $paid = app(ChapaService::class)->verifyAndRecord($transaction->tx_ref);
        $this->assertNull($paid->fresh()->payment_receipt_sent_at);
        $replayed = app(ChapaService::class)->verifyAndRecord($transaction->tx_ref);

        $this->assertSame(PaymentStatus::Paid, $paid->payment_status);
        $this->assertSame(OrderStatus::PaymentConfirmed, $paid->status);
        $this->assertSame('paid', $transaction->fresh()->status);
        $this->assertSame(PaymentStatus::Paid, $replayed->payment_status);
        $this->assertNotNull($replayed->fresh()->payment_receipt_sent_at);
        Http::assertSentCount(1);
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
        Mail::assertSent(OrderPaymentConfirmed::class, 1);
        Mail::assertSent(OrderPaymentConfirmed::class, function (OrderPaymentConfirmed $mail): bool {
            $html = $mail->render();
            $this->assertStringContainsString('Current order status:', $html);
            $this->assertStringContainsString('Order Received', $html);

            return true;
        });
        Mail::assertSent(OrderStatusUpdated::class, 1);
        $this->assertNotNull($order->fresh()->payment_receipt_sent_at);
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
        $call = ChapaWebhookCall::query()->sole();
        $this->assertFalse($call->signature_valid);
        $this->assertSame('rejected', $call->processing_status);
        $this->assertSame(401, $call->http_status);
        $this->assertNull($call->request_payload);
        $this->assertNull($call->event);
        $this->assertNull($call->verification_payload);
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

    public function test_verification_honors_the_initialized_mode_after_current_configuration_changes(): void
    {
        [$order, $transaction] = $this->createPaymentAttempt();
        config()->set('services.chapa.mode', 'live');
        Http::fake(['*' => Http::response($this->verification($transaction->tx_ref))]);

        $paid = app(ChapaService::class)->verifyAndRecord($transaction->tx_ref);

        $this->assertSame(PaymentStatus::Paid, $paid->payment_status);
        $this->assertSame(PaymentStatus::Paid, $order->fresh()->payment_status);
        $this->assertSame('paid', $transaction->fresh()->status);
    }

    public function test_correcting_the_current_mode_allows_reconciliation_of_an_existing_attempt(): void
    {
        [$order, $transaction] = $this->createPaymentAttempt();
        config()->set('services.chapa.mode', 'live');
        $verification = $this->verification($transaction->tx_ref);
        $verification['data']['mode'] = 'live';
        Http::fake(['*' => Http::response($verification)]);

        $paid = app(ChapaService::class)->verifyAndRecord($transaction->tx_ref);

        $this->assertSame(PaymentStatus::Paid, $paid->payment_status);
        $this->assertSame(PaymentStatus::Paid, $order->fresh()->payment_status);
        $this->assertSame('live', $transaction->fresh()->mode);
    }

    public function test_verified_failure_marks_the_current_order_and_attempt_failed(): void
    {
        [$order, $transaction] = $this->createPaymentAttempt();
        $verification = $this->verification($transaction->tx_ref);
        $verification['data']['status'] = 'failed';
        Http::fake(['*' => Http::response($verification)]);

        $failed = app(ChapaService::class)->verifyAndRecord($transaction->tx_ref);

        $this->assertSame(PaymentStatus::Failed, $failed->payment_status);
        $this->assertSame(PaymentStatus::Failed, $order->fresh()->payment_status);
        $this->assertSame('failed', $transaction->fresh()->status);
    }

    public function test_mismatch_log_identifies_safe_fields_without_logging_references(): void
    {
        [$order, $transaction] = $this->createPaymentAttempt();
        $verification = $this->verification($transaction->tx_ref);
        $verification['data']['amount'] = '1.00';
        $verification['data']['currency'] = 'USD';
        $verification['data']['mode'] = 'live';
        $verification['data']['tx_ref'] = 'a-different-merchant-reference';
        Http::fake(['*' => Http::response($verification)]);
        Log::shouldReceive('warning')->once()->with(
            'Chapa verification details mismatch',
            \Mockery::on(function (array $context) use ($order, $transaction): bool {
                $this->assertSame($order->id, $context['order_id']);
                $this->assertSame($transaction->id, $context['transaction_id']);
                $this->assertSame(
                    ['reference', 'transaction_amount', 'order_amount', 'currency', 'mode'],
                    $context['fields'],
                );
                $this->assertSame(1.0, $context['received']['amount']);
                $this->assertSame('USD', $context['received']['currency']);
                $this->assertSame('live', $context['received']['mode']);
                $this->assertArrayNotHasKey('tx_ref', $context['received']);

                return true;
            }),
        );

        try {
            app(ChapaService::class)->verifyAndRecord($transaction->tx_ref);
            $this->fail('Mismatched verification details were accepted.');
        } catch (PaymentException $exception) {
            $this->assertSame(422, $exception->httpStatus);
        }

        $this->assertSame(PaymentStatus::Pending, $order->fresh()->payment_status);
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

    public function test_return_reconciles_an_existing_attempt_after_the_mode_is_corrected(): void
    {
        [$order, $transaction] = $this->createPaymentAttempt();
        config()->set('services.chapa.mode', 'live');
        $verification = $this->verification($transaction->tx_ref);
        $verification['data']['mode'] = 'live';
        Http::fake(['*' => Http::response($verification)]);

        $this->withSession(['kima_order_access' => $order->id])
            ->get('/payment/chapa/return?trx_ref='.rawurlencode($transaction->tx_ref))
            ->assertRedirect(route('orders.track', ['order' => $order->order_number]))
            ->assertSessionHas('success', 'Payment verified. Your Kima order is confirmed.');

        $this->assertSame(PaymentStatus::Paid, $order->fresh()->payment_status);
        $this->assertSame('paid', $transaction->fresh()->status);
    }

    public function test_return_records_a_verified_failed_payment_without_marking_it_paid(): void
    {
        [$order, $transaction] = $this->createPaymentAttempt();
        $verification = $this->verification($transaction->tx_ref);
        $verification['data']['status'] = 'failed';
        Http::fake(['*' => Http::response($verification)]);

        $this->withSession(['kima_order_access' => $order->id])
            ->get('/payment/chapa/return?trx_ref='.rawurlencode($transaction->tx_ref))
            ->assertRedirect(route('orders.track', ['order' => $order->order_number]))
            ->assertSessionHas('error', 'Payment has not been confirmed. Your order is saved; check its status again or retry securely from the tracking page.');

        $this->assertSame(PaymentStatus::Failed, $order->fresh()->payment_status);
        $this->assertSame('failed', $transaction->fresh()->status);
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

    public function test_v1_initialization_accepts_a_documented_success_response_without_mode(): void
    {
        $order = $this->createOrder();
        Http::fake(['*' => Http::response([
            'status' => 'success',
            'data' => ['checkout_url' => 'https://checkout.chapa.co/test-checkout'],
        ])]);

        $url = app(ChapaService::class)->initialize($order);

        $this->assertSame('https://checkout.chapa.co/test-checkout', $url);
        $this->assertDatabaseHas('payment_transactions', [
            'order_id' => $order->id,
            'mode' => 'test',
            'api_version' => 'v1',
            'status' => 'initialized',
        ]);
    }

    public function test_initialization_logs_a_specific_safe_failure_reason(): void
    {
        $order = $this->createOrder();
        Http::fake(['*' => Http::response([
            'status' => 'error',
            'message' => 'Invalid API key',
            'error' => ['code' => 'UNAUTHORIZED'],
        ], 403)]);
        Log::shouldReceive('warning')->once()->with(
            'Chapa initialization rejected',
            \Mockery::on(fn (array $context): bool => ($context['reason'] ?? null) === 'http_error'
                && ($context['http_status'] ?? null) === 403
                && ($context['chapa_error_code'] ?? null) === 'UNAUTHORIZED'
                && ! str_contains(json_encode($context), 'secret-key')),
        );

        try {
            app(ChapaService::class)->initialize($order);
            $this->fail('An unauthorized initialization was accepted.');
        } catch (PaymentException $exception) {
            $this->assertSame(502, $exception->httpStatus);
        }
    }

    public function test_key_environment_mismatch_is_rejected_before_creating_an_attempt(): void
    {
        config()->set('services.chapa.secret_key', 'CHAPA_LIVE_secret');
        config()->set('services.chapa.mode', 'test');
        config()->set('services.chapa.api_version', 'auto');
        $order = $this->createOrder();
        Http::fake();

        try {
            app(ChapaService::class)->initialize($order);
            $this->fail('A live key was accepted in test mode.');
        } catch (PaymentException $exception) {
            $this->assertSame(503, $exception->httpStatus);
            $this->assertStringContainsString('does not match CHAPA_MODE', $exception->getMessage());
        }

        Http::assertNothingSent();
        $this->assertSame(0, $order->paymentTransactions()->count());
    }

    public function test_v2_initialization_uses_minor_units_idempotency_and_a_global_checkout_without_mode(): void
    {
        config()->set('services.chapa.secret_key', 'CHAPA_TEST_secret');
        config()->set('services.chapa.api_version', 'auto');
        // An old saved v1 host must not capture an auto-detected v2 request.
        config()->set('services.chapa.base_url', 'https://api.chapa.co');
        $order = $this->createOrder();
        Http::fake(['*' => Http::response([
            'status' => 'success',
            'data' => ['checkout_url' => 'https://checkout.chapa.global/CH0Vn2VASWCi'],
        ])]);

        $url = app(ChapaService::class)->initialize($order);

        $transaction = $order->paymentTransactions()->firstOrFail();
        $this->assertSame('https://checkout.chapa.global/CH0Vn2VASWCi', $url);
        $this->assertSame(20, strlen($transaction->tx_ref));
        $this->assertSame('v2', $transaction->api_version);
        $this->assertSame('CH0Vn2VASWCi', $transaction->chapa_reference);
        $this->assertSame('test', $transaction->mode);
        Http::assertSent(function ($request) use ($transaction, $order): bool {
            return $request->method() === 'POST'
                && $request->url() === 'https://api.chapa.global/v2/payments/hosted'
                && $request->header('Authorization')[0] === 'Bearer CHAPA_TEST_secret'
                && $request->header('Idempotency-Key')[0] === $transaction->tx_ref
                && $request['amount'] === 250000
                && $request['currency'] === 'ETB'
                && $request['merchant_reference'] === $transaction->tx_ref
                && $request['customer']['email'] === 'buyer@example.com'
                && $request['customer']['phone_number'] === '251911000000'
                && $request['customization']['title'] === "Kima Gifts · {$order->order_number}"
                && str_contains($request['customization']['description'], "Payment of ETB 2,500.00 for order {$order->order_number}")
                && str_contains($request['return_url'], 'trx_ref='.rawurlencode($transaction->tx_ref));
        });
    }

    public function test_failed_v2_initialization_reuses_the_same_attempt_and_idempotency_key(): void
    {
        config()->set('services.chapa.secret_key', 'CHAPA_TEST_secret');
        config()->set('services.chapa.api_version', 'v2');
        config()->set('services.chapa.base_url', 'https://api.chapa.global');
        $order = $this->createOrder();
        Http::fake(['*' => Http::sequence()
            ->push(['status' => 'error', 'message' => 'Temporarily unavailable'], 500)
            ->push(['status' => 'success', 'data' => ['checkout_url' => 'https://checkout.chapa.global/CHRETRY123']])]);

        try {
            app(ChapaService::class)->initialize($order);
            $this->fail('The failed initialization was accepted.');
        } catch (PaymentException $exception) {
            $this->assertSame(502, $exception->httpStatus);
        }
        $transaction = $order->paymentTransactions()->firstOrFail();
        $reference = $transaction->tx_ref;
        $this->assertSame('initialization_failed', $transaction->status);

        $url = app(ChapaService::class)->initialize($order->fresh());

        $this->assertSame('https://checkout.chapa.global/CHRETRY123', $url);
        $this->assertSame(1, $order->paymentTransactions()->count());
        $this->assertSame($reference, $transaction->fresh()->tx_ref);
        $this->assertSame('initialized', $transaction->fresh()->status);
        $idempotencyKeys = [];
        Http::assertSent(function ($request) use (&$idempotencyKeys): bool {
            $idempotencyKeys[] = $request->header('Idempotency-Key')[0];

            return true;
        });
        $this->assertSame([$reference, $reference], $idempotencyKeys);
    }

    public function test_v2_verification_uses_the_stored_version_and_validates_minor_units_and_references(): void
    {
        $order = $this->createOrder();
        $transaction = $this->initializeV2($order);

        $paid = app(ChapaService::class)->verifyAndRecord((string) $transaction->chapa_reference);

        $this->assertSame(PaymentStatus::Paid, $paid->payment_status);
        $this->assertSame(OrderStatus::PaymentConfirmed, $paid->status);
        $this->assertSame('paid', $transaction->fresh()->status);
        $this->assertSame($transaction->chapa_reference, $paid->payment_reference);
        Http::assertSent(fn ($request): bool => $request->method() === 'GET'
            && $request->url() === 'https://api.chapa.global/v2/payments/CH0Vn2VASWCi/verify');
    }

    public function test_v2_verification_reconciles_a_decimal_order_total_with_order_number_metadata(): void
    {
        $order = $this->createOrder();
        $order->update(['total_amount' => 9.75]);
        $transaction = $this->initializeV2($order, ['amount' => 975]);

        $this->assertSame(20, strlen($transaction->tx_ref));
        $this->assertSame('v2', $transaction->api_version);
        $this->assertEquals(9.75, $transaction->amount);
        Http::assertSent(fn ($request): bool => $request->url() === 'https://api.chapa.global/v2/payments/hosted'
            && $request['amount'] === 975
            && $request['merchant_reference'] === $transaction->tx_ref
            && $request['meta']['order_id'] === $order->order_number
            && $request['meta']['order_id'] !== (string) $order->id);

        $paid = app(ChapaService::class)->verifyAndRecord($transaction->tx_ref);

        $this->assertSame(PaymentStatus::Paid, $paid->payment_status);
        $this->assertSame('paid', $transaction->fresh()->status);
    }

    public function test_v2_verification_accepts_the_reported_service_fee_without_changing_the_order_total(): void
    {
        $order = $this->createOrder();
        $order->update(['total_amount' => 9.75]);
        $transaction = $this->initializeV2($order, ['amount' => 999, 'service_fee' => 24]);

        $paid = app(ChapaService::class)->verifyAndRecord($transaction->tx_ref);

        $this->assertSame(PaymentStatus::Paid, $paid->payment_status);
        $this->assertSame('paid', $transaction->fresh()->status);
        $this->assertEquals(9.75, $paid->total_amount);
        $this->assertEquals(9.75, $transaction->fresh()->amount);
    }

    public function test_v2_verification_accepts_an_exact_gross_amount_even_when_a_fee_is_reported(): void
    {
        $order = $this->createOrder();
        $order->update(['total_amount' => 9.75]);
        $transaction = $this->initializeV2($order, ['amount' => 975, 'service_fee' => 24]);

        $paid = app(ChapaService::class)->verifyAndRecord($transaction->tx_ref);

        $this->assertSame(PaymentStatus::Paid, $paid->payment_status);
        $this->assertEquals(9.75, $paid->total_amount);
    }

    #[DataProvider('invalidV2ServiceFees')]
    public function test_v2_verification_rejects_invalid_or_inconsistent_service_fees(
        array $overrides,
        string $checkoutReference,
    ): void {
        $order = $this->createOrder();
        $order->update(['total_amount' => 9.75]);
        $transaction = $this->initializeV2($order, $overrides, 200, $checkoutReference);

        try {
            app(ChapaService::class)->verifyAndRecord($transaction->tx_ref);
            $this->fail('An invalid service-fee response was accepted.');
        } catch (PaymentException $exception) {
            $this->assertSame(422, $exception->httpStatus);
        }

        $this->assertSame(PaymentStatus::Pending, $order->fresh()->payment_status);
        $this->assertSame(OrderStatus::OrderReceived, $order->fresh()->status);
        $this->assertSame('initialized', $transaction->fresh()->status);
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function invalidV2ServiceFees(): array
    {
        return [
            'missing fee' => [['amount' => 999], 'CHFEE-MISSING'],
            'wrong fee' => [['amount' => 999, 'service_fee' => 25], 'CHFEE-WRONG'],
            'negative fee' => [['amount' => 951, 'service_fee' => -24], 'CHFEE-NEGATIVE'],
            'malformed fee' => [['amount' => 999, 'service_fee' => 'not-a-number'], 'CHFEE-MALFORMED'],
            'overpayment' => [['amount' => 1000, 'service_fee' => 24], 'CHFEE-OVERPAID'],
        ];
    }

    public function test_v2_verification_does_not_mix_gross_and_net_matches_when_the_order_changed(): void
    {
        $order = $this->createOrder();
        $order->update(['total_amount' => 9.75]);
        $transaction = $this->initializeV2($order, ['amount' => 999, 'service_fee' => 24]);
        $order->update(['total_amount' => 9.99]);

        try {
            app(ChapaService::class)->verifyAndRecord($transaction->tx_ref);
            $this->fail('Gross and net matches from different expected amounts were combined.');
        } catch (PaymentException $exception) {
            $this->assertSame(422, $exception->httpStatus);
        }

        $this->assertSame(PaymentStatus::Pending, $order->fresh()->payment_status);
        $this->assertSame('initialized', $transaction->fresh()->status);
    }

    public function test_v2_verification_rejects_a_tampered_minor_unit_amount(): void
    {
        $order = $this->createOrder();
        $transaction = $this->initializeV2($order, ['amount' => 100]);

        try {
            app(ChapaService::class)->verifyAndRecord($transaction->tx_ref);
            $this->fail('A mismatched v2 amount was accepted.');
        } catch (PaymentException $exception) {
            $this->assertSame(422, $exception->httpStatus);
        }

        $this->assertSame(PaymentStatus::Pending, $order->fresh()->payment_status);
        $this->assertSame(OrderStatus::OrderReceived, $order->fresh()->status);
        $this->assertSame('initialized', $transaction->fresh()->status);
    }

    public function test_v2_success_webhook_is_independently_verified_before_fulfillment(): void
    {
        $order = $this->createOrder();
        $transaction = $this->initializeV2($order, ['amount' => 250300, 'service_fee' => 300]);
        $json = json_encode([
            'webhook_type' => 'payment',
            'event' => 'payment.success',
            'status' => 'success',
            'mode' => 'test',
            'currency' => 'ETB',
            'amount' => '250300',
            'service_fee' => '300',
            'merchant_reference' => $transaction->tx_ref,
            'chapa_reference' => $transaction->chapa_reference,
        ], JSON_THROW_ON_ERROR);
        $signature = hash_hmac('sha256', $json, 'webhook-secret');

        $response = $this->call('POST', '/webhooks/chapa', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_CHAPA_SIGNATURE' => $signature,
        ], $json);

        $response->assertOk()->assertJson([
            'received' => true,
            'status' => 'paid',
            'processing_status' => 'processed',
            'verification' => [
                'amount' => '2503.00',
                'amount_minor_units' => 250300,
                'service_fee' => '3.00',
                'service_fee_minor_units' => 300,
                'net_amount' => '2500.00',
            ],
        ]);
        $this->assertSame(PaymentStatus::Paid, $order->fresh()->payment_status);
        $call = ChapaWebhookCall::query()->sole();
        $this->assertSame('payment.success', $call->event);
        $this->assertSame(250300, $call->verification_payload['amount_minor_units']);
        $this->assertSame(300, $call->verification_payload['service_fee_minor_units']);
        $this->assertSame('2500.00', $call->verification_payload['net_amount']);
        $this->assertSame('300', $call->request_payload['service_fee']);
        Http::assertSent(fn ($request): bool => $request->method() === 'GET'
            && str_ends_with($request->url(), '/v2/payments/CH0Vn2VASWCi/verify'));
    }

    public function test_v2_webhook_status_alone_does_not_mark_an_order_paid_when_verification_is_pending(): void
    {
        $order = $this->createOrder();
        $transaction = $this->initializeV2($order, [], 404);
        $json = json_encode([
            'webhook_type' => 'payment',
            'event' => 'payment.success',
            'status' => 'success',
            'mode' => 'test',
            'merchant_reference' => $transaction->tx_ref,
            'chapa_reference' => $transaction->chapa_reference,
        ], JSON_THROW_ON_ERROR);
        $signature = hash_hmac('sha256', $json, 'webhook-secret');

        $response = $this->call('POST', '/webhooks/chapa', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_CHAPA_SIGNATURE' => $signature,
        ], $json);

        $response->assertStatus(503)->assertJson(['received' => false]);
        $this->assertSame(PaymentStatus::Pending, $order->fresh()->payment_status);
        $this->assertSame(OrderStatus::OrderReceived, $order->fresh()->status);
        $this->assertSame('initialized', $transaction->fresh()->status);
    }

    public function test_retry_redirects_to_tracking_when_the_existing_attempt_is_verified_paid(): void
    {
        [$order, $transaction] = $this->createPaymentAttempt();
        Http::fake(['*' => Http::response($this->verification($transaction->tx_ref))]);

        $this->withSession(['kima_order_access' => $order->id])
            ->postJson('/payment/chapa/retry', ['order_number' => $order->order_number])
            ->assertRedirect(route('orders.track', ['order' => $order->order_number]))
            ->assertSessionHas('kima_clear_cart', true)
            ->assertSessionHas('kima_clear_cart_order', $order->order_number);

        $this->assertSame(1, $order->paymentTransactions()->count());
        $this->assertSame(PaymentStatus::Paid, $order->fresh()->payment_status);
        Mail::assertSent(OrderPaymentConfirmed::class, 1);
        Http::assertSentCount(1);
        Http::assertSent(fn ($request): bool => $request->method() === 'GET');
    }

    public function test_retry_does_not_initialize_another_attempt_while_verification_is_pending(): void
    {
        [$order, $transaction] = $this->createPaymentAttempt();
        Http::fake(['*' => Http::response(['status' => 'error', 'message' => 'Transaction not found'], 404)]);

        $this->withSession(['kima_order_access' => $order->id])
            ->postJson('/payment/chapa/retry', ['order_number' => $order->order_number])
            ->assertUnprocessable()->assertJsonValidationErrors('order_number');

        $this->assertSame(1, $order->paymentTransactions()->count());
        $this->assertSame(PaymentStatus::Pending, $order->fresh()->payment_status);
        $this->assertSame('initialized', $transaction->fresh()->status);
        Mail::assertNothingSent();
        Http::assertSentCount(1);
        Http::assertSent(fn ($request): bool => $request->method() === 'GET');
    }

    public function test_retry_reuses_an_initialized_hosted_url_after_verifying_it(): void
    {
        [$order, $transaction] = $this->createPaymentAttempt();
        $checkoutUrl = 'https://checkout.chapa.co/existing-checkout';
        $transaction->update(['checkout_url' => $checkoutUrl]);
        $verification = $this->verification($transaction->tx_ref);
        $verification['data']['status'] = 'pending';
        Http::fake(['*' => Http::response($verification)]);

        $this->withSession(['kima_order_access' => $order->id])
            ->postJson('/payment/chapa/retry', ['order_number' => $order->order_number])
            ->assertRedirect($checkoutUrl);

        $this->assertSame(1, $order->paymentTransactions()->count());
        $this->assertSame(PaymentStatus::Pending, $order->fresh()->payment_status);
        $this->assertSame('initialized', $transaction->fresh()->status);
        Http::assertSentCount(1);
        Http::assertSent(fn ($request): bool => $request->method() === 'GET');
    }

    public function test_retry_creates_a_new_attempt_only_after_an_authoritative_failure(): void
    {
        [$order, $transaction] = $this->createPaymentAttempt();
        $transaction->update(['checkout_url' => 'https://checkout.chapa.co/old-checkout']);
        $failed = $this->verification($transaction->tx_ref);
        $failed['data']['status'] = 'failed';
        $newUrl = 'https://checkout.chapa.co/new-checkout';
        Http::fakeSequence()
            ->push($failed)
            ->push(['status' => 'success', 'data' => ['checkout_url' => $newUrl, 'mode' => 'test']]);

        $this->withSession(['kima_order_access' => $order->id])
            ->postJson('/payment/chapa/retry', ['order_number' => $order->order_number])
            ->assertRedirect($newUrl);

        $this->assertSame(2, $order->paymentTransactions()->count());
        $this->assertSame('failed', $transaction->fresh()->status);
        $this->assertSame(PaymentStatus::Pending, $order->fresh()->payment_status);
        $this->assertNotSame($transaction->tx_ref, $order->fresh()->chapa_tx_ref);
        Mail::assertNothingSent();
        Http::assertSentCount(2);
        Http::assertSent(fn ($request): bool => $request->method() === 'POST'
            && str_ends_with($request->url(), '/v1/transaction/initialize'));
    }

    public function test_webhook_audit_stores_sanitized_call_and_returns_verification(): void
    {
        [$order, $transaction] = $this->createPaymentAttempt();
        Http::fake(['*' => Http::response($this->verification($transaction->tx_ref))]);

        $response = $this->signedWebhook([
            'event' => 'charge.success',
            'tx_ref' => $transaction->tx_ref,
            'customer' => ['email' => 'buyer@example.com'],
            'auth_value' => '123456',
            'nested' => ['client_secret' => 'do-not-store'],
        ]);

        $response->assertOk()->assertJson([
            'received' => true,
            'status' => 'paid',
            'processing_status' => 'processed',
            'verification' => [
                'status' => 'success',
                'amount' => '2500.00',
                'currency' => 'ETB',
                'merchant_reference' => $transaction->tx_ref,
                'chapa_reference' => 'CHAPA-REF-1',
                'mode' => 'test',
            ],
        ]);
        $call = ChapaWebhookCall::query()->sole();
        $this->assertTrue($call->signature_valid);
        $this->assertSame('payload_hmac_sha256', $call->signature_method);
        $this->assertSame('processed', $call->processing_status);
        $this->assertSame(200, $call->http_status);
        $this->assertSame(1, $call->delivery_count);
        $this->assertSame($order->id, $call->order_id);
        $this->assertSame($transaction->id, $call->payment_transaction_id);
        $this->assertSame('paid', $call->processed_payload['payment_status']);
        $this->assertSame('buyer@example.com', $call->request_payload['customer']['email']);
        $this->assertSame('[redacted]', $call->request_payload['auth_value']);
        $this->assertSame('[redacted]', $call->request_payload['nested']['client_secret']);
        $this->assertSame('2500.00', $call->verification_payload['amount']);
        $this->assertNull($call->error_message);
    }

    public function test_duplicate_webhook_delivery_is_acknowledged_without_reverification(): void
    {
        [$order, $transaction] = $this->createPaymentAttempt();
        Http::fake(['*' => Http::response($this->verification($transaction->tx_ref))]);
        $payload = ['event' => 'charge.success', 'tx_ref' => $transaction->tx_ref];

        $this->signedWebhook($payload)->assertOk()->assertJson(['received' => true]);
        $this->signedWebhook($payload)->assertOk()->assertJson([
            'received' => true,
            'duplicate' => true,
            'delivery_count' => 2,
            'verification' => ['status' => 'success'],
        ]);

        $this->assertSame(1, ChapaWebhookCall::query()->count());
        $this->assertSame(2, ChapaWebhookCall::query()->sole()->delivery_count);
        $this->assertSame(PaymentStatus::Paid, $order->fresh()->payment_status);
        Http::assertSentCount(1);
        Mail::assertSent(OrderPaymentConfirmed::class, 1);
    }

    public function test_retryable_webhook_failure_is_logged_and_reprocessed_on_retry(): void
    {
        [$order, $transaction] = $this->createPaymentAttempt();
        Http::fake(['*' => Http::sequence()
            ->push(['status' => 'error', 'message' => 'Transaction not found'], 404)
            ->push($this->verification($transaction->tx_ref))]);
        $payload = ['event' => 'charge.success', 'tx_ref' => $transaction->tx_ref];

        $this->signedWebhook($payload)->assertStatus(503)->assertJson([
            'received' => false,
            'processing_status' => 'pending',
        ]);
        $this->signedWebhook($payload)->assertOk()->assertJson([
            'received' => true,
            'delivery_count' => 2,
            'processing_status' => 'processed',
            'verification' => ['status' => 'success'],
        ]);

        $call = ChapaWebhookCall::query()->sole();
        $this->assertSame(2, $call->delivery_count);
        $this->assertSame('processed', $call->processing_status);
        $this->assertSame(200, $call->http_status);
        $this->assertSame('success', $call->verification_payload['status']);
        $this->assertSame(PaymentStatus::Paid, $order->fresh()->payment_status);
        Http::assertSentCount(2);
    }

    public function test_rejected_webhook_event_is_logged_without_contacting_chapa(): void
    {
        [$order, $transaction] = $this->createPaymentAttempt();
        Http::fake();

        $this->signedWebhook([
            'event' => 'charge.unknown',
            'tx_ref' => $transaction->tx_ref,
        ])->assertUnprocessable()->assertJson([
            'received' => false,
            'processing_status' => 'rejected',
        ]);

        $call = ChapaWebhookCall::query()->sole();
        $this->assertTrue($call->signature_valid);
        $this->assertSame('charge.unknown', $call->event);
        $this->assertSame(422, $call->http_status);
        $this->assertSame('charge.unknown', $call->request_payload['event']);
        $this->assertNull($call->verification_payload);
        $this->assertSame(PaymentStatus::Pending, $order->fresh()->payment_status);
        Http::assertNothingSent();
    }

    public function test_verification_endpoint_returns_verification_and_latest_webhook_summary(): void
    {
        [$order, $transaction] = $this->createPaymentAttempt();
        Http::fake(['*' => Http::response($this->verification($transaction->tx_ref))]);
        $this->signedWebhook(['event' => 'charge.success', 'tx_ref' => $transaction->tx_ref])
            ->assertOk();
        $paidAt = $transaction->fresh()->paid_at;
        $historyCount = $order->histories()->count();

        $this->withSession(['kima_order_access' => $order->id])
            ->postJson('/payment/chapa/verify', ['order_number' => $order->order_number])
            ->assertOk()
            ->assertJsonPath('paid', true)
            ->assertJsonPath('verification.status', 'success')
            ->assertJsonPath('verification.amount', '2500.00')
            ->assertJsonPath('verification.merchant_reference', $transaction->tx_ref)
            ->assertJsonPath('webhook.received', true)
            ->assertJsonPath('webhook.event', 'charge.success')
            ->assertJsonPath('webhook.delivery_count', 1);

        $this->assertSame(1, ChapaWebhookCall::query()->count());
        $this->assertSame($historyCount, $order->histories()->count());
        $this->assertSame($paidAt->timestamp, $transaction->fresh()->paid_at->timestamp);
        Http::assertSentCount(2);
    }

    public function test_verification_endpoint_reports_when_no_webhook_has_arrived(): void
    {
        [$order, $transaction] = $this->createPaymentAttempt();
        Http::fake(['*' => Http::response($this->verification($transaction->tx_ref))]);

        $this->withSession(['kima_order_access' => $order->id])
            ->postJson('/payment/chapa/verify', ['order_number' => $order->order_number])
            ->assertOk()
            ->assertJsonPath('paid', true)
            ->assertJsonPath('verification.status', 'success')
            ->assertJsonPath('webhook.received', false);

        $this->assertSame(0, ChapaWebhookCall::query()->count());
        Http::assertSentCount(1);
    }

    public function test_fresh_paid_webhook_reverification_rejects_a_tampered_amount(): void
    {
        [$order, $transaction] = $this->createPaymentAttempt();
        $tampered = $this->verification($transaction->tx_ref);
        $tampered['data']['amount'] = '1.00';
        Http::fake(['*' => Http::sequence()
            ->push($this->verification($transaction->tx_ref))
            ->push($tampered)]);
        $payload = ['event' => 'charge.success', 'tx_ref' => $transaction->tx_ref];
        $this->signedWebhook($payload)->assertOk();
        $paidAt = $transaction->fresh()->paid_at;

        $this->signedWebhook($payload + ['created_at' => '2026-12-18T12:00:00Z'])
            ->assertUnprocessable()
            ->assertJsonPath('received', false)
            ->assertJsonPath('processing_status', 'failed')
            ->assertJsonPath('verification.amount', '1.00');

        $this->assertSame(PaymentStatus::Paid, $order->fresh()->payment_status);
        $this->assertSame('paid', $transaction->fresh()->status);
        $this->assertSame($paidAt->timestamp, $transaction->fresh()->paid_at->timestamp);
        $this->assertSame(2, ChapaWebhookCall::query()->count());
        $this->assertSame('failed', ChapaWebhookCall::query()->latest('id')->first()->processing_status);
        Http::assertSentCount(2);
    }

    public function test_paid_reverification_conflict_does_not_change_the_order_or_attempt(): void
    {
        [$order, $transaction] = $this->createPaymentAttempt();
        $failed = $this->verification($transaction->tx_ref);
        $failed['data']['status'] = 'failed';
        Http::fake(['*' => Http::sequence()
            ->push($this->verification($transaction->tx_ref))
            ->push($failed)]);
        $this->signedWebhook(['event' => 'charge.success', 'tx_ref' => $transaction->tx_ref])
            ->assertOk();
        $paidAt = $transaction->fresh()->paid_at;
        $historyCount = $order->histories()->count();

        $this->withSession(['kima_order_access' => $order->id])
            ->postJson('/payment/chapa/verify', ['order_number' => $order->order_number])
            ->assertStatus(409)
            ->assertJsonPath('received', false)
            ->assertJsonPath('verification.status', 'failed');

        $this->assertSame(PaymentStatus::Paid, $order->fresh()->payment_status);
        $this->assertSame('paid', $transaction->fresh()->status);
        $this->assertSame($paidAt->timestamp, $transaction->fresh()->paid_at->timestamp);
        $this->assertSame($historyCount, $order->histories()->count());
        Http::assertSentCount(2);
    }

    public function test_admin_webhook_audit_endpoints_are_role_protected(): void
    {
        $this->seed(RolePermissionSeeder::class);
        [$order, $transaction] = $this->createPaymentAttempt();
        Http::fake(['*' => Http::response($this->verification($transaction->tx_ref))]);
        $this->signedWebhook(['event' => 'charge.success', 'tx_ref' => $transaction->tx_ref])
            ->assertOk();
        $call = ChapaWebhookCall::query()->sole();

        $this->getJson('/api/v1/admin/chapa-webhooks')->assertForbidden();

        $auditor = User::factory()->create(['is_active' => true]);
        $auditor->assignRole('finance_auditor');
        $this->actingAs($auditor);
        $this->getJson('/api/v1/admin/chapa-webhooks')
            ->assertOk()
            ->assertJsonPath('data.0.id', $call->id)
            ->assertJsonPath('data.0.verification.status', 'success');
        $this->getJson('/api/v1/admin/chapa-webhooks/'.$call->id)
            ->assertOk()
            ->assertJsonPath('data.request_payload.tx_ref', $transaction->tx_ref)
            ->assertJsonPath('data.verification.chapa_reference', 'CHAPA-REF-1');
        $this->postJson('/api/v1/admin/chapa-webhooks/'.$call->id.'/reverify')
            ->assertForbidden();
        $this->get(ChapaWebhookCallResource::getUrl('index'))->assertOk();
        $this->get(ChapaWebhookCallResource::getUrl('view', ['record' => $call]))->assertOk();

        $this->assertSame(PaymentStatus::Paid, $order->fresh()->payment_status);
        Http::assertSentCount(1);
    }

    public function test_operations_manager_can_reverify_a_logged_webhook(): void
    {
        $this->seed(RolePermissionSeeder::class);
        [$order, $transaction] = $this->createPaymentAttempt();
        Http::fake(['*' => Http::sequence()
            ->push(['status' => 'error', 'message' => 'Transaction not found'], 404)
            ->push($this->verification($transaction->tx_ref))]);
        $this->signedWebhook(['event' => 'charge.success', 'tx_ref' => $transaction->tx_ref])
            ->assertStatus(503);
        $call = ChapaWebhookCall::query()->sole();

        $manager = User::factory()->create(['is_active' => true]);
        $manager->assignRole('operations_manager');
        $this->actingAs($manager);
        $this->postJson('/api/v1/admin/chapa-webhooks/'.$call->id.'/reverify')
            ->assertOk()
            ->assertJsonPath('reverified', true)
            ->assertJsonPath('received', true)
            ->assertJsonPath('processing_status', 'processed')
            ->assertJsonPath('verification.status', 'success');

        $call->refresh();
        $this->assertSame('processed', $call->processing_status);
        $this->assertSame(200, $call->http_status);
        $this->assertSame(1, $call->reverification_count);
        $this->assertSame(1, $call->delivery_count);
        $this->assertNotNull($call->last_reverified_at);
        $this->assertSame(PaymentStatus::Paid, $order->fresh()->payment_status);
        Http::assertSentCount(2);
        Mail::assertSent(OrderPaymentConfirmed::class, 1);
    }

    /** @param array<string, mixed> $payload */
    private function signedWebhook(array $payload): TestResponse
    {
        $json = json_encode($payload, JSON_THROW_ON_ERROR);
        $signature = hash_hmac('sha256', $json, 'webhook-secret');

        return $this->call('POST', '/webhooks/chapa', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_CHAPA_SIGNATURE' => $signature,
            'HTTP_USER_AGENT' => 'Kima Webhook Test',
        ], $json);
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

    /** @param array<string, mixed> $verificationOverrides */
    private function initializeV2(
        Order $order,
        array $verificationOverrides = [],
        int $verificationStatus = 200,
        string $checkoutReference = 'CH0Vn2VASWCi',
    ): PaymentTransaction {
        config()->set('services.chapa.secret_key', 'CHAPA_TEST_secret');
        config()->set('services.chapa.api_version', 'v2');
        config()->set('services.chapa.base_url', 'https://api.chapa.global');
        config()->set('services.chapa.mode', 'test');
        $transaction = null;
        Http::fake(function ($request) use (&$transaction, $verificationOverrides, $verificationStatus, $checkoutReference) {
            if (str_ends_with($request->url(), '/v2/payments/hosted')) {
                return Http::response([
                    'status' => 'success',
                    'data' => ['checkout_url' => 'https://checkout.chapa.global/'.$checkoutReference],
                ]);
            }
            if ($verificationStatus !== 200) {
                return Http::response(['status' => 'error', 'message' => 'Payment not found'], $verificationStatus);
            }

            return Http::response($this->v2Verification($transaction, $verificationOverrides));
        });

        app(ChapaService::class)->initialize($order);
        $transaction = $order->paymentTransactions()->firstOrFail();

        return $transaction;
    }

    /** @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function v2Verification(PaymentTransaction $transaction, array $overrides = []): array
    {
        return [
            'status' => 'success',
            'message' => 'Payment verification result',
            'data' => array_merge([
                'status' => 'SUCCESS',
                'amount' => 250000,
                'currency' => 'ETB',
                'merchant_reference' => $transaction->tx_ref,
                'chapa_reference' => $transaction->chapa_reference,
                'payment_method' => 'telebirr',
            ], $overrides),
        ];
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
