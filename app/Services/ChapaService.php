<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\InventoryException;
use App\Exceptions\PaymentException;
use App\Exceptions\PaymentVerificationPendingException;
use App\Mail\OrderStatusUpdated;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\PaymentTransaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

class ChapaService
{
    public function initialize(Order $order): string
    {
        $secret = $this->secret();
        $result = DB::transaction(function () use ($order, $secret): array {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);
            if ($order->payment_gateway !== 'chapa') {
                throw new PaymentException('This order does not use Chapa. Use its original payment flow or contact support.', 409);
            }
            if (! in_array($order->payment_status, [PaymentStatus::Pending, PaymentStatus::Failed], true)
                || $order->status !== OrderStatus::OrderReceived) {
                throw new PaymentException('This order is not eligible for a new payment attempt.', 409);
            }
            if ((float) $order->total_amount <= 0) {
                throw new PaymentException('A payment requires a positive order total.', 422);
            }

            $latest = $order->paymentTransactions()->latest('id')->first();
            if ($latest?->status === 'initialized' && filled($latest->checkout_url)) {
                $expectedMode = strtolower((string) config('services.chapa.mode'));
                $initializedMode = strtolower((string) $latest->mode);
                if ($order->chapa_tx_ref !== $latest->tx_ref
                    || abs((float) $order->total_amount - (float) $latest->amount) > 0.001
                    || ! hash_equals($order->currency, $latest->currency)
                    || ! hash_equals($expectedMode, $initializedMode)) {
                    throw new PaymentException('This order changed or was initialized in another Chapa mode. Please contact support before paying.', 409);
                }

                return ['url' => $latest->checkout_url];
            }
            if ($latest && in_array($latest->status, ['pending', 'initialized', 'paid'], true)) {
                throw new PaymentException('A payment attempt is already being processed. Please check tracking or contact support before retrying.', 409);
            }

            $order->loadMissing(['items', 'occasion', 'package', 'servicePackage', 'artist']);
            $txRef = 'kima-'.Str::lower(Str::random(24));
            $transaction = $order->paymentTransactions()->create([
                'tx_ref' => $txRef,
                'amount' => $order->total_amount,
                'currency' => $order->currency,
                'status' => 'pending',
            ]);
            $order->forceFill(['chapa_tx_ref' => $txRef, 'payment_status' => PaymentStatus::Pending])->save();

            [$firstName, $lastName] = $this->splitName($order->buyer_name);
            $payload = [
                'amount' => number_format((float) $order->total_amount, 2, '.', ''),
                'currency' => $order->currency,
                'email' => $order->buyer_email,
                'first_name' => $firstName,
                'last_name' => $lastName,
                'tx_ref' => $txRef,
                'callback_url' => config('services.chapa.callback_url') ?: route('payment.chapa.callback'),
                'return_url' => config('services.chapa.return_url') ?: route('payment.chapa.return'),
                'customization' => [
                    'title' => 'Kima Gifts',
                    'description' => "Payment for order {$order->order_number} · ".($order->occasion?->name ?? 'Occasion bundle'),
                ],
                'meta' => [
                    'hide_receipt' => false,
                    'payment_reason' => 'Kima occasion gift bundle and service tier order',
                    'invoices' => $this->invoices($order),
                ],
            ];
            $phone = $this->ethiopianPhone($order->buyer_phone);
            if ($phone) {
                $payload['phone_number'] = $phone;
            }

            try {
                $response = $this->client($secret)->post('/v1/transaction/initialize', $payload);
            } catch (Throwable $exception) {
                $transaction->update(['status' => 'initialization_failed']);

                return ['error' => new PaymentException('Unable to reach Chapa. Your order is saved; please try payment again.', 503, $exception)];
            }

            $body = $response->json();
            $checkoutUrl = $body['data']['checkout_url'] ?? null;
            $responseMode = $body['data']['mode'] ?? config('services.chapa.mode');
            $expectedMode = strtolower((string) config('services.chapa.mode'));
            if (! $response->successful() || ($body['status'] ?? null) !== 'success'
                || ! $this->validCheckoutUrl($checkoutUrl) || ! is_scalar($responseMode)
                || ! hash_equals($expectedMode, strtolower((string) $responseMode))) {
                $transaction->update(['status' => 'initialization_failed']);
                Log::warning('Chapa initialization rejected', ['order_id' => $order->id, 'http_status' => $response->status()]);

                return ['error' => new PaymentException('Chapa could not initialize this payment. Your order is saved; please try again.', 502)];
            }

            $transaction->update([
                'status' => 'initialized',
                'checkout_url' => $checkoutUrl,
                'mode' => strtolower((string) $responseMode),
            ]);

            return ['url' => $checkoutUrl];
        });

        if (isset($result['error'])) {
            throw $result['error'];
        }

        return $result['url'];
    }

    public function verifyAndRecord(string $txRef, ?string $event = null): Order
    {
        $transaction = PaymentTransaction::with('order')->where('tx_ref', $txRef)->first();
        if (! $transaction) {
            throw new PaymentException('Unknown payment reference.', 404);
        }
        if ($transaction->order->payment_gateway !== 'chapa'
            || in_array(strtolower((string) $transaction->mode), ['demo', 'manual'], true)) {
            Log::warning('Chapa verification rejected for a non-Chapa order', ['order_id' => $transaction->order_id]);
            throw new PaymentException('This payment attempt does not belong to the Chapa flow.', 409);
        }
        if ($transaction->status === 'paid'
            && $transaction->order->payment_status === PaymentStatus::Paid
            && in_array($event, [null, '', 'charge.success'], true)) {
            return $transaction->order;
        }

        $data = $this->verify($txRef);
        $result = $this->recordVerification($transaction->id, $data, $event);

        if ($result['history'] instanceof OrderStatusHistory) {
            try {
                Mail::to($result['order']->buyer_email)->send(new OrderStatusUpdated($result['order'], $result['history']));
            } catch (Throwable $exception) {
                Log::error('Order payment email could not be sent', ['order_id' => $result['order']->id, 'exception' => $exception->getMessage()]);
            }
        }

        return $result['order'];
    }

    /** @return array<string, mixed> */
    private function verify(string $txRef): array
    {
        try {
            $response = $this->client($this->secret())
                ->get('/v1/transaction/verify/'.rawurlencode($txRef));
        } catch (Throwable $exception) {
            throw new PaymentVerificationPendingException('Chapa is temporarily unreachable. Your payment has not been marked as paid; please check again shortly.', 503, $exception);
        }

        $body = $response->json();
        $message = strtolower((string) ($body['message'] ?? ''));
        $notReady = $response->serverError()
            || in_array($response->status(), [404, 425, 429], true)
            || (in_array($response->status(), [400, 409, 422], true)
                && preg_match('/not[ _-]?found|pending|processing|not[ _-]?ready/', $message));
        if ($notReady) {
            throw new PaymentVerificationPendingException('Chapa has not made this transaction available for verification yet. No order has been marked as paid; please check again shortly.', 503);
        }
        if (! $response->successful() || ($body['status'] ?? null) !== 'success' || ! is_array($body['data'] ?? null)) {
            throw new PaymentException('Chapa could not verify this transaction.', 422);
        }

        return $body['data'];
    }

    /** @return array{order: Order, history: ?OrderStatusHistory} */
    private function recordVerification(int $transactionId, array $data, ?string $event): array
    {
        return DB::transaction(function () use ($transactionId, $data, $event): array {
            $transaction = PaymentTransaction::query()->lockForUpdate()->findOrFail($transactionId);
            $order = Order::query()->lockForUpdate()->findOrFail($transaction->order_id);
            if ($transaction->status === 'paid'
                && $order->payment_status === PaymentStatus::Paid
                && in_array($event, [null, '', 'charge.success'], true)) {
                return ['order' => $order, 'history' => null];
            }

            $this->assertVerificationMatches($transaction, $order, $data);
            $referenceData = $data['reference'] ?? $data['ref_id'] ?? '';
            if (! is_scalar($data['status'] ?? null) || ! is_scalar($referenceData)) {
                throw new PaymentException('Chapa returned an invalid transaction status or reference.', 422);
            }
            $verifiedStatus = strtolower((string) $data['status']);
            $status = $this->eventStatus($event, $verifiedStatus);
            $reference = (string) $referenceData;
            $mode = strtolower((string) $data['mode']);
            $history = null;

            if (in_array($status, ['refunded', 'reversed'], true) && $transaction->status === $status) {
                return ['order' => $order, 'history' => null];
            }

            if ($status === 'success') {
                if ($reference === '') {
                    throw new PaymentException('Verified payment is missing its Chapa reference.', 422);
                }
                if ($order->payment_status === PaymentStatus::Refunded || in_array($transaction->status, ['refunded', 'reversed'], true)) {
                    throw new PaymentException('A refunded payment requires manual review before any status change.', 409);
                }
                $wasPaid = $order->payment_status === PaymentStatus::Paid;
                $transaction->update(['status' => 'paid', 'chapa_reference' => $reference, 'mode' => $mode, 'paid_at' => now()]);

                if ($wasPaid) {
                    // Record the duplicate attempt without replacing the successful
                    // attempt that currently owns the order's payment state.
                    Log::critical('Duplicate verified payment received', ['order_id' => $order->id, 'transaction_id' => $transaction->id]);
                    $order->histories()->create(['status' => $order->status, 'public_note' => null, 'internal_note' => "Duplicate verified payment requires refund review. Chapa reference: {$reference}"]);
                } else {
                    $order->forceFill([
                        'payment_status' => PaymentStatus::Paid,
                        'payment_reference' => $reference,
                        'paid_at' => now(),
                        'chapa_tx_ref' => $transaction->tx_ref,
                        'chapa_reference' => $reference,
                    ])->save();

                    if ($order->status === OrderStatus::OrderReceived) {
                        try {
                            $history = app(OrderWorkflow::class)->transition(
                                $order,
                                OrderStatus::PaymentConfirmed,
                                'Payment was independently verified with Chapa. Your order is confirmed.',
                                "Chapa reference: {$reference}",
                            );
                        } catch (InventoryException $exception) {
                            $order->histories()->create([
                                'status' => $order->status,
                                'public_note' => 'Payment was verified. Our team is confirming gift availability before preparation.',
                                'internal_note' => 'Inventory review required: '.$exception->getMessage()." Chapa reference: {$reference}",
                            ]);
                            Log::critical('Verified payment needs inventory review', ['order_id' => $order->id, 'reason' => $exception->getMessage()]);
                        }
                    } else {
                        $order->histories()->create([
                            'status' => $order->status,
                            'public_note' => null,
                            'internal_note' => "Payment received for an order in {$order->status->value}; manual review required. Chapa reference: {$reference}",
                        ]);
                        Log::critical('Payment received for a non-new order', ['order_id' => $order->id, 'status' => $order->status->value]);
                    }
                }
            } elseif (in_array($status, ['refunded', 'reversed'], true)) {
                $changed = $transaction->status !== $status;
                $transaction->update(['status' => $status, 'chapa_reference' => $reference ?: $transaction->chapa_reference, 'mode' => $mode]);
                $otherPaidAttempt = $order->paymentTransactions()
                    ->whereKeyNot($transaction->id)->where('status', 'paid')->exists();
                $isCurrentAttempt = hash_equals((string) $order->chapa_tx_ref, $transaction->tx_ref);

                if (! $isCurrentAttempt || $otherPaidAttempt) {
                    Log::critical('Refund requires duplicate-payment review', [
                        'order_id' => $order->id,
                        'transaction_id' => $transaction->id,
                        'other_paid_attempt' => $otherPaidAttempt,
                    ]);
                    if ($changed) {
                        $order->histories()->create([
                            'status' => $order->status,
                            'public_note' => null,
                            'internal_note' => "Chapa payment {$status} on a non-current or duplicate attempt; order payment and inventory were not changed. Reference: {$reference}",
                        ]);
                    }
                } else {
                    $order->forceFill(['payment_status' => PaymentStatus::Refunded, 'chapa_reference' => $reference ?: $order->chapa_reference])->save();
                    app(OrderInventory::class)->restock($order);
                    if ($changed) {
                        $order->histories()->create(['status' => $order->status, 'public_note' => null, 'internal_note' => "Chapa payment {$status}. Reference: {$reference}"]);
                    }
                }
            } elseif (in_array($status, ['failed', 'cancelled'], true)) {
                $changed = $transaction->status !== $status;
                $transaction->update(['status' => $status, 'chapa_reference' => $reference ?: $transaction->chapa_reference, 'mode' => $mode]);
                if ($order->chapa_tx_ref === $transaction->tx_ref
                    && in_array($order->payment_status, [PaymentStatus::Pending, PaymentStatus::Failed], true)) {
                    $order->update(['payment_status' => PaymentStatus::Failed]);
                }
                if ($changed) {
                    $order->histories()->create(['status' => $order->status, 'public_note' => null, 'internal_note' => "Chapa payment {$status}. Reference: {$reference}"]);
                }
            } else {
                $transaction->update([
                    'status' => $transaction->status === 'initialized' ? 'initialized' : 'pending',
                    'mode' => $mode,
                ]);
            }

            return ['order' => $order->fresh(), 'history' => $history];
        });
    }

    private function assertVerificationMatches(PaymentTransaction $transaction, Order $order, array $data): void
    {
        foreach (['amount', 'currency', 'tx_ref', 'mode'] as $field) {
            if (! is_scalar($data[$field] ?? null)) {
                throw new PaymentException('Chapa returned incomplete transaction details.', 422);
            }
        }
        if (! is_numeric($data['amount'])) {
            throw new PaymentException('Chapa returned an invalid transaction amount.', 422);
        }

        $amount = (float) $data['amount'];
        $currency = strtoupper((string) $data['currency']);
        $txRef = (string) $data['tx_ref'];
        $mode = strtolower((string) $data['mode']);
        $expectedMode = strtolower((string) config('services.chapa.mode'));

        if (! hash_equals($transaction->tx_ref, $txRef)
            || abs($amount - (float) $transaction->amount) > 0.001
            || abs($amount - (float) $order->total_amount) > 0.001
            || ! hash_equals($order->currency, $currency)
            || ! hash_equals($expectedMode, $mode)) {
            throw new PaymentException('Verified transaction details do not match this order.', 422);
        }
    }

    private function eventStatus(?string $event, string $verifiedStatus): string
    {
        $matches = match ($event) {
            'charge.success' => $verifiedStatus === 'success',
            'charge.refunded' => in_array($verifiedStatus, ['success', 'refunded'], true),
            'charge.reversed' => in_array($verifiedStatus, ['success', 'reversed'], true),
            'charge.failed/cancelled' => in_array($verifiedStatus, ['failed', 'cancelled', 'failed/cancelled'], true),
            default => $event === null || $event === '',
        };
        if (! $matches) {
            throw new PaymentException('The webhook event and verified transaction status disagree.', 422);
        }

        return match ($event) {
            'charge.success' => 'success',
            'charge.refunded' => 'refunded',
            'charge.reversed' => 'reversed',
            'charge.failed/cancelled' => 'failed',
            default => $verifiedStatus === 'failed/cancelled' ? 'failed' : $verifiedStatus,
        };
    }

    private function client(string $secret)
    {
        return Http::baseUrl(rtrim((string) config('services.chapa.base_url'), '/'))
            ->withToken($secret)
            ->acceptJson()
            ->asJson()
            ->timeout((int) config('services.chapa.timeout', 15));
    }

    private function secret(): string
    {
        $secret = (string) config('services.chapa.secret_key');
        if ($secret === '') {
            throw new PaymentException('Chapa is not configured.', 503);
        }

        return $secret;
    }

    private function validCheckoutUrl(mixed $url): bool
    {
        if (! is_string($url) || ! filter_var($url, FILTER_VALIDATE_URL)) {
            return false;
        }
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return $scheme === 'https' && ($host === 'chapa.co' || str_ends_with($host, '.chapa.co'));
    }

    /** @return array{0: string, 1: string} */
    private function splitName(string $name): array
    {
        $parts = preg_split('/\s+/', trim($name)) ?: ['Customer'];
        $first = array_shift($parts) ?: 'Customer';

        return [$first, implode(' ', $parts) ?: $first];
    }

    private function ethiopianPhone(string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', $phone) ?? '';
        if (strlen($digits) === 12 && str_starts_with($digits, '251')) {
            $digits = '0'.substr($digits, 3);
        }

        return strlen($digits) === 10 && preg_match('/^0[97]\d{8}$/', $digits) ? $digits : null;
    }

    /** @return array<int, array{key: string, value: string}> */
    private function invoices(Order $order): array
    {
        $invoices = $order->items->map(fn ($item): array => [
            'key' => $item->product_name,
            'value' => $item->quantity.' × '.number_format((float) $item->unit_price, 2),
        ])->all();
        if ($order->package) {
            $bundleLabel = collect([$order->occasion?->name, $order->package->name])->filter()->implode(' · ');
            $invoices[] = ['key' => $bundleLabel, 'value' => number_format((float) $order->package_fee, 2)];
        }
        if ($order->servicePackage) {
            $invoices[] = ['key' => $order->servicePackage->name, 'value' => number_format((float) $order->service_fee, 2)];
        }
        if ($order->artist) {
            $invoices[] = ['key' => $order->artist->name, 'value' => number_format((float) $order->artist_fee, 2)];
        }
        $invoices[] = ['key' => 'Delivery', 'value' => number_format((float) $order->delivery_fee, 2)];

        return $invoices;
    }
}
