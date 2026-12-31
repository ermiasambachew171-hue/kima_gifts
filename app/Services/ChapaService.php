<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\InventoryException;
use App\Exceptions\PaymentException;
use App\Exceptions\PaymentVerificationPendingException;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\PaymentTransaction;
use App\Support\StorefrontData;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class ChapaService
{
    public function initialize(Order $order): string
    {
        $secret = $this->secret();
        $version = $this->apiVersion($secret);
        $expectedMode = $this->mode();
        $this->assertKeyMatchesMode($secret, $expectedMode);
        $result = DB::transaction(function () use ($order, $secret, $version, $expectedMode): array {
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
            if ($version === 'v2') {
                // Validate the minimum before creating an attempt that could
                // otherwise remain pending and block a corrected retry.
                $this->minorUnits($order->total_amount);
            }

            $latest = $order->paymentTransactions()->latest('id')->first();
            if ($latest?->status === 'initialized' && filled($latest->checkout_url)) {
                if (! $this->attemptMatches($latest, $order, $version, $expectedMode)) {
                    throw new PaymentException('This order changed or was initialized with another Chapa configuration. Please contact support before paying.', 409);
                }

                return ['url' => $latest->checkout_url];
            }
            if ($latest && in_array($latest->status, ['pending', 'initialized', 'paid'], true)) {
                throw new PaymentException('A payment attempt is already being processed. Please check tracking or contact support before retrying.', 409);
            }

            $order->loadMissing(['items', 'occasion', 'package', 'servicePackage', 'artist']);
            $reuseFailedInitialization = $latest?->status === 'initialization_failed'
                && $this->attemptMatches($latest, $order, $version, $expectedMode);
            if ($reuseFailedInitialization) {
                // A timeout can happen after Chapa accepted the request. Reuse
                // both the merchant reference and v2 Idempotency-Key on retry.
                $transaction = $latest;
                $transaction->update([
                    'status' => 'pending',
                    'checkout_url' => null,
                    'chapa_reference' => null,
                    'paid_at' => null,
                ]);
            } else {
                $txRef = 'kima-'.Str::lower(Str::random($version === 'v2' ? 15 : 24));
                $transaction = $order->paymentTransactions()->create([
                    'tx_ref' => $txRef,
                    'amount' => $order->total_amount,
                    'currency' => $order->currency,
                    'status' => 'pending',
                    'mode' => $expectedMode,
                    'api_version' => $version,
                ]);
            }
            $txRef = $transaction->tx_ref;
            $order->forceFill(['chapa_tx_ref' => $txRef, 'payment_status' => PaymentStatus::Pending])->save();

            $payload = $version === 'v2'
                ? $this->v2InitializationPayload($order, $txRef)
                : $this->v1InitializationPayload($order, $txRef);

            try {
                $client = $this->client($secret, $version);
                if ($version === 'v2') {
                    $client = $client->withHeader('Idempotency-Key', $txRef);
                }
                $response = $client->post(
                    $version === 'v2' ? '/v2/payments/hosted' : '/v1/transaction/initialize',
                    $payload,
                );
            } catch (Throwable $exception) {
                $transaction->update(['status' => 'initialization_failed']);
                Log::warning('Chapa initialization transport failed', [
                    'order_id' => $order->id,
                    'transaction_id' => $transaction->id,
                    'api_version' => $version,
                    'reason' => 'transport_error',
                    'exception' => $exception::class,
                ]);

                return ['error' => new PaymentException('Unable to reach Chapa. Your order is saved; please try payment again.', 503, $exception)];
            }

            $body = $response->json();
            $reason = $this->initializationFailureReason($response, $body, $version, $expectedMode);
            if ($reason !== null) {
                $transaction->update(['status' => 'initialization_failed']);
                Log::warning('Chapa initialization rejected', [
                    'order_id' => $order->id,
                    'transaction_id' => $transaction->id,
                    'api_version' => $version,
                    'http_status' => $response->status(),
                    'reason' => $reason,
                    'chapa_message' => $this->responseMessage($body),
                    'chapa_error_code' => $this->responseErrorCode($body),
                ]);

                return ['error' => new PaymentException('Chapa could not initialize this payment. Your order is saved; please try again.', 502)];
            }

            $checkoutUrl = $body['data']['checkout_url'];
            $transaction->update([
                'status' => 'initialized',
                'checkout_url' => $checkoutUrl,
                'chapa_reference' => $version === 'v2' ? $this->checkoutReference($checkoutUrl) : null,
                'mode' => $expectedMode,
                'api_version' => $version,
            ]);

            return ['url' => $checkoutUrl];
        });

        if (isset($result['error'])) {
            throw $result['error'];
        }

        return $result['url'];
    }

    public function verifyAndRecord(string $reference, ?string $event = null): Order
    {
        $result = $this->verifyAndRecordWithDetails($reference, $event);
        if ($result['error'] instanceof PaymentException) {
            throw $result['error'];
        }

        return $result['order'];
    }

    /**
     * Verify and record a payment while retaining the safe provider fields for
     * webhook audits and authorized verification responses. Payment errors are
     * returned so an audit can be committed with the attempt; the legacy
     * verifyAndRecord() wrapper above rethrows them for existing callers.
     *
     * @return array{order: Order, transaction: PaymentTransaction, verification: array<string, mixed>|null, error: PaymentException|null, replayed: bool, history: OrderStatusHistory|null}
     */
    public function verifyAndRecordWithDetails(
        string $reference,
        ?string $event = null,
        bool $refreshPaid = false,
        bool $notify = true,
    ): array {
        $transaction = PaymentTransaction::with('order')
            ->where('tx_ref', $reference)
            ->orWhere('chapa_reference', $reference)
            ->first();
        if (! $transaction) {
            throw new PaymentException('Unknown payment reference.', 404);
        }
        if ($transaction->order->payment_gateway !== 'chapa'
            || in_array(strtolower((string) $transaction->mode), ['demo', 'manual'], true)) {
            Log::warning('Chapa verification rejected for a non-Chapa order', ['order_id' => $transaction->order_id]);
            throw new PaymentException('This payment attempt does not belong to the Chapa flow.', 409);
        }
        if (! $refreshPaid
            && $transaction->status === 'paid'
            && $transaction->order->payment_status === PaymentStatus::Paid
            && in_array($event, [null, '', 'charge.success', 'payment.success'], true)) {
            // A previous transport failure must not permanently suppress the
            // receipt; the persisted sent marker makes this replay safe.
            $result = [
                'order' => $transaction->order,
                'transaction' => $transaction,
                'verification' => null,
                'error' => null,
                'replayed' => true,
                'history' => null,
            ];
            if ($notify) {
                $this->sendVerificationNotifications($result);
            }

            return $result;
        }

        $data = null;
        try {
            $data = $this->verify($transaction);
            $recorded = $this->recordVerification($transaction->id, $data, $event, $refreshPaid);
        } catch (PaymentException $exception) {
            return [
                'order' => $transaction->order->fresh(),
                'transaction' => $transaction->fresh(),
                'verification' => $data === null ? null : $this->verificationInformation($data, $transaction),
                'error' => $exception,
                'replayed' => false,
                'history' => null,
            ];
        }

        $transaction = $transaction->fresh();
        $result = [
            'order' => $recorded['order'],
            'transaction' => $transaction,
            'verification' => $this->verificationInformation($data, $transaction),
            'error' => null,
            'replayed' => false,
            'history' => $recorded['history'],
        ];
        if ($notify) {
            $this->sendVerificationNotifications($result);
        }

        return $result;
    }

    /** @param array<string, mixed> $result */
    public function sendVerificationNotifications(array $result): void
    {
        $order = $result['order'];
        $history = $result['history'] ?? null;
        $mailer = app(CustomerMailer::class);
        if ($order->payment_status === PaymentStatus::Paid) {
            $mailer->paymentConfirmed($order);
        }
        if ($history instanceof OrderStatusHistory
            && $history->status !== OrderStatus::PaymentConfirmed
            && filled($history->public_note)) {
            // Inventory-review and other customer-facing notes remain separate
            // from the receipt; internal-only failure/refund audits are not mailed.
            $mailer->statusUpdated($order, $history);
        }
    }

    /** @return array<string, mixed> */
    private function verificationInformation(array $data, PaymentTransaction $transaction): array
    {
        $serviceFee = $data['service_fee'] ?? null;
        $netAmount = $data['net_amount'] ?? null;

        return [
            'api_version' => $this->transactionVersion($transaction),
            'status' => strtolower((string) ($data['status'] ?? '')),
            'amount' => isset($data['amount']) ? (string) $data['amount'] : null,
            'amount_minor_units' => $data['amount_minor_units'] ?? null,
            'currency' => isset($data['currency']) ? strtoupper((string) $data['currency']) : null,
            'merchant_reference' => isset($data['tx_ref']) ? (string) $data['tx_ref'] : null,
            'chapa_reference' => isset($data['reference']) || isset($data['ref_id'])
                ? (string) ($data['reference'] ?? $data['ref_id'])
                : null,
            'mode' => isset($data['mode']) ? strtolower((string) $data['mode']) : null,
            'service_fee' => $serviceFee === null ? null : (string) $serviceFee,
            'service_fee_minor_units' => $data['service_fee_minor_units'] ?? null,
            'net_amount' => $netAmount === null ? null : (string) $netAmount,
            'verified_at' => now()->toISOString(),
        ];
    }

    /** @return array<string, mixed> */
    private function verify(PaymentTransaction $transaction): array
    {
        $version = $this->transactionVersion($transaction);
        $reference = $version === 'v2' && filled($transaction->chapa_reference)
            ? $transaction->chapa_reference
            : $transaction->tx_ref;
        try {
            $response = $this->client($this->secret(), $version)->get(
                ($version === 'v2' ? '/v2/payments/' : '/v1/transaction/verify/')
                .rawurlencode((string) $reference).($version === 'v2' ? '/verify' : ''),
            );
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

        return $version === 'v2'
            ? $this->normalizeV2Verification($body['data'], $body, $transaction)
            : $body['data'];
    }

    /** @return array{order: Order, history: ?OrderStatusHistory} */
    private function recordVerification(
        int $transactionId,
        array $data,
        ?string $event,
        bool $validatePaidReplay = false,
    ): array {
        return DB::transaction(function () use ($transactionId, $data, $event, $validatePaidReplay): array {
            $transaction = PaymentTransaction::query()->lockForUpdate()->findOrFail($transactionId);
            $order = Order::query()->lockForUpdate()->findOrFail($transaction->order_id);
            $successEvent = in_array($event, [null, '', 'charge.success', 'payment.success'], true);
            $paidAttempt = $validatePaidReplay && $successEvent
                && $transaction->status === 'paid'
                && $order->payment_status === PaymentStatus::Paid;
            $currentPaidReplay = $paidAttempt
                && hash_equals((string) $order->chapa_tx_ref, (string) $transaction->tx_ref);
            if (! $validatePaidReplay && $transaction->status === 'paid'
                && $order->payment_status === PaymentStatus::Paid
                && $successEvent) {
                return ['order' => $order, 'history' => null];
            }

            $this->assertVerificationMatches($transaction, $order, $data);
            $referenceData = $data['reference'] ?? $data['ref_id'] ?? '';
            if (! is_scalar($data['status'] ?? null) || ! is_scalar($referenceData)) {
                throw new PaymentException('Chapa returned an invalid transaction status or reference.', 422);
            }
            $verifiedStatus = strtolower((string) $data['status']);
            $status = $this->eventStatus($event, $verifiedStatus);
            if ($paidAttempt && $status !== 'success') {
                throw new PaymentException('Chapa did not reconfirm the recorded payment. No order status was changed; manual review is required.', 409);
            }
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
                if ($currentPaidReplay) {
                    // The fresh response passed every check for the same paid
                    // attempt. Preserve its original paid timestamp and do not
                    // misreport this re-verification as a duplicate payment.
                    $transaction->update(['status' => 'paid', 'chapa_reference' => $reference, 'mode' => $mode]);

                    return ['order' => $order->fresh(), 'history' => null];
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
                            $history = $order->histories()->create([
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
        $expectedMode = $this->mode();
        $transactionMode = strtolower((string) $transaction->mode);
        $version = $this->transactionVersion($transaction);
        $received = ['amount' => $amount, 'currency' => $currency, 'mode' => $mode];

        $referenceMatches = hash_equals((string) $transaction->tx_ref, $txRef);
        if ($version === 'v2') {
            // Chapa may report either the initialized gross amount or that
            // amount plus its explicitly reported service fee. Compare in
            // integer minor units and never infer a fee from the difference.
            $expectedTransactionAmount = $this->decimalToMinorUnits($transaction->amount);
            $expectedOrderAmount = $this->decimalToMinorUnits($order->total_amount);
            $grossAmount = $data['amount_minor_units'];
            $serviceFee = $data['service_fee_minor_units'];
            $netAmount = $grossAmount - $serviceFee;
            $hasServiceFee = $data['service_fee_provided'];

            $grossTransactionMatches = $grossAmount === $expectedTransactionAmount;
            $grossOrderMatches = $grossAmount === $expectedOrderAmount;
            $netTransactionMatches = $hasServiceFee && $netAmount === $expectedTransactionAmount;
            $netOrderMatches = $hasServiceFee && $netAmount === $expectedOrderAmount;
            // A gross match to one record and a net match to the other must
            // never be combined after the order total has changed.
            $expectedAmountsMatch = $expectedTransactionAmount === $expectedOrderAmount;
            $transactionAmountMatches = $expectedAmountsMatch && ($grossTransactionMatches || $netTransactionMatches);
            $orderAmountMatches = $expectedAmountsMatch && ($grossOrderMatches || $netOrderMatches);

            $received['service_fee'] = $hasServiceFee ? (float) $data['service_fee'] : null;
            $received['net_amount'] = $hasServiceFee ? (float) $data['net_amount'] : null;
        } else {
            $transactionAmountMatches = abs($amount - (float) $transaction->amount) <= 0.001;
            $orderAmountMatches = abs($amount - (float) $order->total_amount) <= 0.001;
        }

        $currencyMatches = hash_equals((string) $order->currency, $currency);
        $currentModeMatches = hash_equals($expectedMode, $mode);
        $initializedModeMatches = $transactionMode !== '' && hash_equals($transactionMode, $mode);

        // The initialized mode preserves the environment of an existing attempt
        // if configuration changes later. The current mode also allows an
        // administrator to correct a misconfigured environment and reconcile
        // that attempt. A verified mode matching neither record is still rejected.
        $modeMatches = $currentModeMatches || $initializedModeMatches;
        $mismatches = [];
        if (! $referenceMatches) {
            $mismatches[] = 'reference';
        }
        if (! $transactionAmountMatches) {
            $mismatches[] = 'transaction_amount';
        }
        if (! $orderAmountMatches) {
            $mismatches[] = 'order_amount';
        }
        if (! $currencyMatches) {
            $mismatches[] = 'currency';
        }
        if (! $modeMatches) {
            $mismatches[] = 'mode';
        }

        if ($mismatches !== []) {
            Log::warning('Chapa verification details mismatch', [
                'order_id' => $order->id,
                'transaction_id' => $transaction->id,
                'api_version' => $version,
                'fields' => $mismatches,
                'expected' => [
                    'transaction_amount' => (float) $transaction->amount,
                    'order_amount' => (float) $order->total_amount,
                    'currency' => (string) $order->currency,
                    'current_mode' => $expectedMode,
                    'initialized_mode' => $transactionMode,
                ],
                'received' => $received,
            ]);

            throw new PaymentException('Verified transaction details do not match this order.', 422);
        }
    }

    private function eventStatus(?string $event, string $verifiedStatus): string
    {
        $matches = match ($event) {
            'charge.success', 'payment.success' => $verifiedStatus === 'success',
            'charge.refunded' => in_array($verifiedStatus, ['success', 'refunded'], true),
            'charge.reversed' => in_array($verifiedStatus, ['success', 'reversed'], true),
            'charge.failed/cancelled' => in_array($verifiedStatus, ['failed', 'cancelled', 'failed/cancelled'], true),
            'payment.failed' => $verifiedStatus === 'failed',
            'payment.cancelled' => $verifiedStatus === 'cancelled',
            'payment.incomplete' => $verifiedStatus === 'incomplete',
            'payment.auth_needed' => $verifiedStatus === 'auth_needed',
            'payment.blocked' => $verifiedStatus === 'blocked',
            default => $event === null || $event === '',
        };
        if (! $matches) {
            throw new PaymentException('The webhook event and verified transaction status disagree.', 422);
        }

        return match ($event) {
            'charge.success', 'payment.success' => 'success',
            'charge.refunded' => 'refunded',
            'charge.reversed' => 'reversed',
            'charge.failed/cancelled', 'payment.failed' => 'failed',
            'payment.cancelled' => 'cancelled',
            default => $verifiedStatus === 'failed/cancelled' ? 'failed' : $verifiedStatus,
        };
    }

    private function client(string $secret, ?string $version = null)
    {
        $version ??= $this->apiVersion($secret);

        return Http::baseUrl($this->baseUrl($version))
            ->withToken($secret)
            ->acceptJson()
            ->asJson()
            ->timeout((int) config('services.chapa.timeout', 15));
    }

    private function baseUrl(string $version): string
    {
        $default = $version === 'v2' ? 'https://api.chapa.global' : 'https://api.chapa.co';
        $configured = rtrim(trim((string) config('services.chapa.base_url')), '/');
        if ($configured === '') {
            return $default;
        }

        // Existing installations often have the legacy host saved. Do not send
        // a v2 payload to that host merely because auto-detection selected v2.
        $host = strtolower((string) parse_url($configured, PHP_URL_HOST));
        $expectedHost = $version === 'v2' ? 'api.chapa.global' : 'api.chapa.co';
        if (in_array($host, ['api.chapa.co', 'api.chapa.global'], true) && $host !== $expectedHost) {
            return $default;
        }

        return $configured;
    }

    private function apiVersion(string $secret): string
    {
        $configured = strtolower(trim((string) config('services.chapa.api_version', 'auto')));
        if (in_array($configured, ['v1', 'v2'], true)) {
            return $configured;
        }
        if (! in_array($configured, ['', 'auto'], true)) {
            throw new PaymentException('Chapa API version must be auto, v1, or v2.', 503);
        }
        if (preg_match('/^CHAPA_(?:TEST|LIVE)_/i', $secret)) {
            return 'v2';
        }

        $host = strtolower((string) parse_url((string) config('services.chapa.base_url'), PHP_URL_HOST));

        return $host === 'api.chapa.global' ? 'v2' : 'v1';
    }

    private function transactionVersion(PaymentTransaction $transaction): string
    {
        return strtolower((string) ($transaction->api_version ?: 'v1')) === 'v2' ? 'v2' : 'v1';
    }

    private function mode(): string
    {
        $mode = strtolower(trim((string) config('services.chapa.mode', 'test')));
        if (! in_array($mode, ['test', 'live'], true)) {
            throw new PaymentException('Chapa mode must be test or live.', 503);
        }

        return $mode;
    }

    private function assertKeyMatchesMode(string $secret, string $expectedMode): void
    {
        if (preg_match('/^(?:CHAPA_|CHASECK_)(TEST|LIVE)[_-]/i', $secret, $matches)
            && ! hash_equals($expectedMode, strtolower($matches[1]))) {
            throw new PaymentException('The Chapa key environment does not match CHAPA_MODE. Check the merchant dashboard configuration.', 503);
        }
    }

    private function secret(): string
    {
        $secret = trim((string) config('services.chapa.secret_key'));
        if ($secret === '') {
            throw new PaymentException('Chapa is not configured.', 503);
        }

        return $secret;
    }

    private function validCheckoutUrl(mixed $url, string $version = 'v1'): bool
    {
        if (! is_string($url) || ! filter_var($url, FILTER_VALIDATE_URL)) {
            return false;
        }
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $port = parse_url($url, PHP_URL_PORT);
        if ($scheme !== 'https' || ($port !== null && $port !== 443)
            || parse_url($url, PHP_URL_USER) !== null || parse_url($url, PHP_URL_PASS) !== null) {
            return false;
        }

        $domains = $version === 'v2' ? ['chapa.co', 'chapa.global'] : ['chapa.co'];
        foreach ($domains as $domain) {
            if ($host === $domain || str_ends_with($host, '.'.$domain)) {
                return true;
            }
        }

        return false;
    }

    private function checkoutReference(string $url): ?string
    {
        $path = parse_url($url, PHP_URL_PATH);
        if (! is_string($path)) {
            return null;
        }
        $reference = rawurldecode(basename(rtrim($path, '/')));

        return preg_match('/^[A-Za-z0-9_-]{1,190}$/', $reference) ? $reference : null;
    }

    private function attemptMatches(
        PaymentTransaction $transaction,
        Order $order,
        string $version,
        string $expectedMode,
    ): bool {
        return hash_equals((string) $order->chapa_tx_ref, (string) $transaction->tx_ref)
            && abs((float) $order->total_amount - (float) $transaction->amount) <= 0.001
            && hash_equals($order->currency, (string) $transaction->currency)
            && hash_equals($expectedMode, strtolower((string) $transaction->mode))
            && hash_equals($version, $this->transactionVersion($transaction));
    }

    private function paymentDescription(Order $order): string
    {
        return "Payment of {$order->currency} ".number_format((float) $order->total_amount, 2)
            ." for order {$order->order_number} · ".($order->occasion?->name ?? 'Occasion bundle');
    }

    /** @return array<string, mixed> */
    private function v1InitializationPayload(Order $order, string $txRef): array
    {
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
                'title' => "Kima Gifts · {$order->order_number}",
                'description' => $this->paymentDescription($order),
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

        return $payload;
    }

    /** @return array<string, mixed> */
    private function v2InitializationPayload(Order $order, string $txRef): array
    {
        if (strlen($txRef) > 20) {
            throw new PaymentException('Chapa v2 merchant references cannot exceed 20 characters.', 422);
        }
        [$firstName, $lastName] = $this->splitName($order->buyer_name);
        $customer = [
            'first_name' => $firstName,
            'last_name' => $lastName,
            'email' => $order->buyer_email,
        ];
        $phone = $this->internationalPhone($order->buyer_phone);
        if ($phone) {
            $customer['phone_number'] = $phone;
        }
        $returnUrl = (string) (config('services.chapa.return_url') ?: route('payment.chapa.return'));
        if (! preg_match('/[?&](?:trx_ref|tx_ref|reference)=/', $returnUrl)) {
            $returnUrl .= (str_contains($returnUrl, '?') ? '&' : '?').http_build_query(['trx_ref' => $txRef]);
        }

        return [
            'amount' => $this->minorUnits($order->total_amount),
            'currency' => $order->currency,
            'merchant_reference' => $txRef,
            'customer' => $customer,
            'return_url' => $returnUrl,
            'customization' => [
                'title' => "Kima Gifts · {$order->order_number}",
                'description' => $this->paymentDescription($order),
            ],
            'meta' => [
                'order_id' => $order->order_number,
                'payment_reason' => 'Kima occasion gift bundle and service tier order',
            ],
        ];
    }

    private function minorUnits(mixed $amount): int
    {
        $units = $this->decimalToMinorUnits($amount);
        if ($units < 100) {
            throw new PaymentException('Chapa v2 requires a minimum payment of 1.00 in the order currency.', 422);
        }

        return $units;
    }

    private function decimalToMinorUnits(mixed $amount): int
    {
        if (! is_numeric($amount)) {
            throw new PaymentException('A payment requires a valid order total.', 422);
        }
        $minorUnits = ((float) $amount) * 100;
        $units = (int) round($minorUnits);
        if (abs($minorUnits - $units) > 0.0001) {
            throw new PaymentException('A payment requires an order total with at most two decimal places.', 422);
        }

        return $units;
    }

    private function v2MinorUnits(mixed $value, string $field): int
    {
        $number = is_numeric($value) ? (float) $value : NAN;
        if (! is_finite($number)
            || floor($number) !== $number
            || $number > PHP_INT_MAX
            || $number < PHP_INT_MIN) {
            throw new PaymentException("Chapa returned an invalid {$field}.", 422);
        }

        return (int) $number;
    }

    /** @return array<string, mixed> */
    private function normalizeV2Verification(array $data, array $body, PaymentTransaction $transaction): array
    {
        foreach (['amount', 'currency', 'status', 'merchant_reference'] as $field) {
            if (! is_scalar($data[$field] ?? null)) {
                throw new PaymentException('Chapa returned incomplete transaction details.', 422);
            }
        }
        $amount = $this->v2MinorUnits($data['amount'], 'minor-unit transaction amount');
        if ($amount < 0) {
            throw new PaymentException('Chapa returned an invalid minor-unit transaction amount.', 422);
        }
        $hasServiceFee = array_key_exists('service_fee', $data);
        $serviceFee = $hasServiceFee
            ? $this->v2MinorUnits($data['service_fee'], 'minor-unit service fee')
            : 0;
        if ($serviceFee < 0 || $serviceFee > $amount) {
            throw new PaymentException('Chapa returned an invalid minor-unit service fee.', 422);
        }
        $mode = $data['mode'] ?? $body['mode'] ?? $transaction->mode;
        $reference = $data['chapa_reference'] ?? '';
        if (! is_scalar($mode) || ! is_scalar($reference)) {
            throw new PaymentException('Chapa returned invalid transaction mode or reference details.', 422);
        }

        return [
            'status' => strtolower((string) $data['status']),
            'amount' => number_format($amount / 100, 2, '.', ''),
            'service_fee' => $hasServiceFee ? number_format($serviceFee / 100, 2, '.', '') : null,
            'net_amount' => $hasServiceFee ? number_format(($amount - $serviceFee) / 100, 2, '.', '') : null,
            'currency' => strtoupper((string) $data['currency']),
            'tx_ref' => (string) $data['merchant_reference'],
            'mode' => strtolower((string) $mode),
            'reference' => (string) $reference,
            'amount_minor_units' => $amount,
            'service_fee_minor_units' => $serviceFee,
            'service_fee_provided' => $hasServiceFee,
        ];
    }

    private function initializationFailureReason($response, mixed $body, string $version, string $expectedMode): ?string
    {
        if (! $response->successful()) {
            return 'http_error';
        }
        if (! is_array($body)) {
            return 'invalid_json';
        }
        if (($body['status'] ?? null) !== 'success') {
            return 'invalid_status';
        }
        if (! is_array($body['data'] ?? null)) {
            return 'invalid_data';
        }
        $checkoutUrl = $body['data']['checkout_url'] ?? null;
        if (! $this->validCheckoutUrl($checkoutUrl, $version)) {
            return 'invalid_checkout_url';
        }
        $responseMode = $body['data']['mode'] ?? $body['mode'] ?? null;
        if ($responseMode !== null && (! is_scalar($responseMode)
            || ! hash_equals($expectedMode, strtolower((string) $responseMode)))) {
            return 'mode_mismatch';
        }
        if ($version === 'v2' && ! $this->checkoutReference($checkoutUrl)) {
            return 'missing_chapa_reference';
        }

        return null;
    }

    private function responseMessage(mixed $body): ?string
    {
        return is_array($body) && is_scalar($body['message'] ?? null)
            ? substr(trim((string) $body['message']), 0, 500)
            : null;
    }

    private function responseErrorCode(mixed $body): ?string
    {
        return is_array($body) && is_array($body['error'] ?? null) && is_scalar($body['error']['code'] ?? null)
            ? substr((string) $body['error']['code'], 0, 100)
            : null;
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

    private function internationalPhone(string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', $phone) ?? '';
        if (strlen($digits) === 10 && preg_match('/^0[97]\d{8}$/', $digits)) {
            $digits = '251'.substr($digits, 1);
        }

        return strlen($digits) === 12 && preg_match('/^251[97]\d{8}$/', $digits) ? $digits : null;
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
            $artistLabel = collect([$order->artist->name, $order->artist_service])->filter()->implode(' · ');
            $invoices[] = ['key' => $artistLabel, 'value' => number_format((float) $order->artist_fee, 2)];
        }
        [$bundleDelivery, $serviceDelivery] = StorefrontData::deliverySnapshot($order);
        $invoices[] = ['key' => 'Gift bundle delivery', 'value' => number_format($bundleDelivery, 2)];
        $invoices[] = ['key' => 'Service tier delivery / equipment', 'value' => number_format($serviceDelivery, 2)];
        $invoices[] = ['key' => "Total ({$order->currency})", 'value' => number_format((float) $order->total_amount, 2)];

        return $invoices;
    }
}
