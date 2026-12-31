<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Exceptions\PaymentException;
use App\Exceptions\PaymentVerificationPendingException;
use App\Models\ChapaWebhookCall;
use App\Models\Order;
use App\Models\PaymentTransaction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use JsonException;
use Throwable;

class ChapaWebhookService
{
    public function __construct(private readonly ChapaService $chapa) {}

    public function handle(Request $request): JsonResponse
    {
        $raw = $request->getContent();
        $payloadHash = hash('sha256', $raw);
        $secret = (string) config('services.chapa.webhook_secret');
        if ($secret === '') {
            return $this->rejectUnauthenticated($request, $payloadHash, 503, 'Webhook is not configured.');
        }

        $signatureMethod = $this->validSignatureMethod($request, $secret);
        if ($signatureMethod === null) {
            return $this->rejectUnauthenticated($request, $payloadHash, 401, 'Invalid webhook signature.');
        }

        // Scope deduplication to the webhook credential and environment as well
        // as the exact authenticated bytes. Invalid attempts never use this key.
        $deliveryKey = hash_hmac(
            'sha256',
            strtolower((string) config('services.chapa.mode'))."\0".$raw,
            $secret,
        );
        [$call, $duplicate] = $this->findOrCreateDelivery($request, $payloadHash, $deliveryKey, $signatureMethod);
        if ($duplicate) {
            if ($this->isActivelyProcessing($call)) {
                return $this->processingResponse($call);
            }
            if ($call->http_status !== null && $call->http_status < 500 && $call->processing_status !== 'processing') {
                try {
                    $this->replayPaidReceipt($call);
                } catch (Throwable $exception) {
                    // A receipt transport problem must not turn a durable,
                    // already-processed delivery into another fulfillment attempt.
                    report($exception);
                }

                return $this->duplicateResponse($call);
            }
        }

        $this->beginProcessing($call);
        if (strlen($raw) > 65536) {
            return $this->errorResponse($call, 'Webhook payload is too large.', 413);
        }

        try {
            $payload = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return $this->errorResponse($call, 'Webhook payload must be valid JSON.', 400);
        }
        if (! is_array($payload)) {
            return $this->errorResponse($call, 'Webhook payload must be a JSON object.', 422);
        }

        $this->recordPayload($call, $payload);

        return $this->processPayload($call, $payload);
    }

    public function reverify(ChapaWebhookCall $call): JsonResponse
    {
        $reference = $call->merchant_reference ?: $call->chapa_reference;
        if (blank($reference)) {
            return $this->errorResponse(
                $call,
                'This audit record has no payment reference to re-verify.',
                422,
                extra: ['reverified' => true],
            );
        }
        if ($this->isActivelyProcessing($call)) {
            return $this->processingResponse($call, ['reverified' => true]);
        }

        $this->beginProcessing($call, true);

        return $this->verifyReference(
            $call,
            $reference,
            filled($call->event) ? $call->event : null,
            ['reverified' => true],
        );
    }

    private function findOrCreateDelivery(
        Request $request,
        string $payloadHash,
        string $deliveryKey,
        string $signatureMethod,
    ): array {
        return DB::transaction(function () use ($request, $payloadHash, $deliveryKey, $signatureMethod): array {
            $call = ChapaWebhookCall::query()->where('delivery_key', $deliveryKey)->lockForUpdate()->first();
            if ($call) {
                $call->forceFill([
                    'delivery_count' => $call->delivery_count + 1,
                    'signature_method' => $signatureMethod,
                    'last_received_at' => now(),
                    'ip_address' => $this->ipAddress($request),
                    'user_agent' => $this->userAgent($request),
                ])->save();

                return [$call, true];
            }

            return [ChapaWebhookCall::create([
                'delivery_key' => $deliveryKey,
                'payload_hash' => $payloadHash,
                'signature_valid' => true,
                'signature_method' => $signatureMethod,
                'processing_status' => 'received',
                'ip_address' => $this->ipAddress($request),
                'user_agent' => $this->userAgent($request),
                'first_received_at' => now(),
                'last_received_at' => now(),
            ]), false];
        });
    }

    private function rejectUnauthenticated(
        Request $request,
        string $payloadHash,
        int $httpStatus,
        string $message,
    ): JsonResponse {
        $call = ChapaWebhookCall::create([
            'payload_hash' => $payloadHash,
            'signature_valid' => false,
            'processing_status' => 'received',
            'ip_address' => $this->ipAddress($request),
            'user_agent' => $this->userAgent($request),
            'first_received_at' => now(),
            'last_received_at' => now(),
        ]);

        // Do not parse or retain event fields from an unauthenticated request.
        return $this->errorResponse($call, $message, $httpStatus);
    }

    private function validSignatureMethod(Request $request, string $secret): ?string
    {
        $payloadSignature = $request->header('x-chapa-signature');
        $expectedPayload = hash_hmac('sha256', $request->getContent(), $secret);
        if (is_string($payloadSignature)
            && preg_match('/^[a-f0-9]{64}$/i', $payloadSignature)
            && hash_equals($expectedPayload, strtolower($payloadSignature))) {
            return 'payload_hmac_sha256';
        }

        // Legacy/v1 configurations may use Chapa's optional secret-signature
        // header. Current v2 payload signatures are preferred above.
        $chapaSignature = $request->header('chapa-signature');
        $expectedChapa = hash_hmac('sha256', $secret, $secret);
        if (is_string($chapaSignature)
            && preg_match('/^[a-f0-9]{64}$/i', $chapaSignature)
            && hash_equals($expectedChapa, strtolower($chapaSignature))) {
            return 'secret_hmac_sha256';
        }

        return null;
    }

    private function beginProcessing(ChapaWebhookCall $call, bool $reverification = false): void
    {
        $call->forceFill([
            'processing_status' => 'processing',
            'processing_started_at' => now(),
            'http_status' => null,
            'verification_payload' => null,
            'processed_payload' => null,
            'response_payload' => null,
            'error_message' => null,
            'processed_at' => null,
            'reverification_count' => $call->reverification_count + ($reverification ? 1 : 0),
            'last_reverified_at' => $reverification ? now() : $call->last_reverified_at,
        ])->save();
    }

    private function recordPayload(ChapaWebhookCall $call, array $payload): void
    {
        $call->forceFill([
            'webhook_type' => $this->text($payload, 'webhook_type', 40),
            'event' => $this->text($payload, 'event', 80),
            'provider_status' => $this->text($payload, 'status', 40),
            'mode' => strtolower($this->text($payload, 'mode', 20)),
            'merchant_reference' => $this->text($payload, 'merchant_reference')
                ?: $this->text($payload, 'tx_ref'),
            'chapa_reference' => $this->text($payload, 'chapa_reference')
                ?: $this->text($payload, 'reference')
                ?: $this->text($payload, 'ref_id'),
            'request_payload' => $this->sanitizeValue($payload),
        ])->save();

        $transaction = $this->findTransaction($call->merchant_reference);
        if (! $transaction && filled($call->chapa_reference)) {
            $transaction = $this->findTransaction($call->chapa_reference);
        }
        if ($transaction) {
            $call->forceFill([
                'order_id' => $transaction->order_id,
                'payment_transaction_id' => $transaction->id,
            ])->save();
            $call->setRelation('paymentTransaction', $transaction);
            $call->setRelation('order', $transaction->order);
        }
    }

    private function findTransaction(?string $reference): ?PaymentTransaction
    {
        if (blank($reference)) {
            return null;
        }

        return PaymentTransaction::with('order')
            ->where(fn ($query) => $query->where('tx_ref', $reference)->orWhere('chapa_reference', $reference))
            ->first();
    }

    private function processPayload(ChapaWebhookCall $call, array $payload): JsonResponse
    {
        $action = $this->payloadAction($call, $payload);
        if ($action['kind'] === 'error') {
            return $this->errorResponse($call, $action['message'], $action['http_status']);
        }
        if ($action['kind'] === 'ignored') {
            return $this->completeCall(
                $call,
                'ignored',
                200,
                ['received' => true, 'ignored' => true, 'message' => 'Payout notifications are recorded but not applied to orders.'],
                processed: ['ignored' => true, 'reason' => 'payout'],
            );
        }

        return $this->verifyReference($call, $action['reference'], $action['event']);
    }

    /** @return array<string, mixed> */
    private function payloadAction(ChapaWebhookCall $call, array $payload): array
    {
        $webhookType = strtolower($this->text($payload, 'webhook_type', 40));
        $event = strtolower($this->text($payload, 'event', 80));
        if ($webhookType === 'payout' || ($webhookType === '' && str_starts_with($event, 'payout.'))) {
            return ['kind' => 'ignored'];
        }

        if ($webhookType !== '') {
            if ($webhookType !== 'payment') {
                return $this->errorAction('This Chapa webhook resource requires manual reconciliation.');
            }
            $events = [
                'payment.success' => 'success',
                'payment.failed' => 'failed',
                'payment.cancelled' => 'cancelled',
                'payment.incomplete' => 'incomplete',
                'payment.auth_needed' => 'auth_needed',
                'payment.blocked' => 'blocked',
            ];
            if (! isset($events[$event])) {
                return $this->errorAction('A supported payment event is required.');
            }
            $status = strtolower($this->text($payload, 'status', 40));
            if (! hash_equals($events[$event], $status)) {
                return $this->errorAction('The payment event and status disagree.');
            }
            if (array_key_exists('mode', $payload) && $payload['mode'] !== null) {
                $mode = strtolower($this->text($payload, 'mode', 20));
                if (! hash_equals(strtolower((string) config('services.chapa.mode')), $mode)) {
                    return $this->errorAction('The webhook environment does not match this store.');
                }
            }
            $reference = $this->text($payload, 'merchant_reference');
            if ($reference === '') {
                return $this->errorAction('A merchant reference is required.');
            }
            $chapaReference = $this->text($payload, 'chapa_reference');
            $transaction = $call->paymentTransaction;
            if ($transaction && $chapaReference !== '' && filled($transaction->chapa_reference)
                && ! hash_equals((string) $transaction->chapa_reference, $chapaReference)) {
                return $this->errorAction('The webhook payment reference does not match this attempt.');
            }

            return ['kind' => 'verify', 'reference' => $reference, 'event' => $event];
        }

        if (! in_array($event, ['charge.success', 'charge.refunded', 'charge.reversed', 'charge.failed/cancelled'], true)) {
            return $this->errorAction('A supported charge event is required.');
        }
        $reference = $this->text($payload, 'tx_ref');
        if ($reference === '') {
            return $this->errorAction('A transaction reference is required.');
        }

        return ['kind' => 'verify', 'reference' => $reference, 'event' => $event];
    }

    /** @return array{kind: string, message: string, http_status: int} */
    private function errorAction(string $message, int $httpStatus = 422): array
    {
        return ['kind' => 'error', 'message' => $message, 'http_status' => $httpStatus];
    }

    private function verifyReference(
        ChapaWebhookCall $call,
        string $reference,
        ?string $event,
        array $extraBody = [],
    ): JsonResponse {
        try {
            [$result, $response] = DB::transaction(function () use ($call, $reference, $event, $extraBody): array {
                $result = $this->chapa->verifyAndRecordWithDetails(
                    $reference,
                    $event,
                    refreshPaid: true,
                    notify: false,
                );
                $response = $this->completeFromResult($call, $result, $extraBody);

                return [$result, $response];
            });
        } catch (PaymentException $exception) {
            $this->reportPaymentException($exception);

            return $this->errorResponse(
                $call,
                $exception->getMessage(),
                $exception->httpStatus,
                $exception instanceof PaymentVerificationPendingException ? 'pending' : 'failed',
                extra: $extraBody,
            );
        } catch (Throwable $exception) {
            report($exception);

            return $this->errorResponse(
                $call,
                'Webhook processing failed. No additional order change was confirmed.',
                500,
                'failed',
                $exception::class,
                $extraBody,
            );
        }

        if (! $result['error']) {
            try {
                $this->chapa->sendVerificationNotifications($result);
            } catch (Throwable $exception) {
                // Payment and its audit are already committed. A mail transport
                // failure must not cause Chapa to repeat fulfillment.
                report($exception);
            }
        }

        return $response;
    }

    private function completeFromResult(ChapaWebhookCall $call, array $result, array $extraBody): JsonResponse
    {
        $order = $result['order'];
        $transaction = $result['transaction'];
        $exception = $result['error'];
        $call->forceFill([
            'order_id' => $order->id,
            'payment_transaction_id' => $transaction->id,
        ])->save();

        $processingStatus = $exception === null
            ? 'processed'
            : ($exception instanceof PaymentVerificationPendingException ? 'pending' : 'failed');
        $httpStatus = $exception?->httpStatus ?? 200;
        $processed = [
            'order_id' => $order->id,
            'order_number' => $order->order_number,
            'payment_status' => $order->payment_status->value,
            'order_status' => $order->status->value,
            'transaction_status' => $transaction->status,
            'verification_replayed' => $result['replayed'],
        ];
        $body = [
            'received' => $exception === null,
            'status' => $order->payment_status->value,
            'orderStatus' => $order->status->value,
            'message' => $exception?->getMessage() ?? 'Webhook processed and payment verification completed.',
        ];
        if ($exception) {
            $this->reportPaymentException($exception);
        }

        return $this->completeCall(
            $call,
            $processingStatus,
            $httpStatus,
            $body,
            $result['verification'],
            $processed,
            $exception?->getMessage(),
            $extraBody,
        );
    }

    private function errorResponse(
        ChapaWebhookCall $call,
        string $message,
        int $httpStatus,
        string $processingStatus = 'rejected',
        ?string $auditError = null,
        array $extra = [],
    ): JsonResponse {
        $processed = $this->processedState($call->order, $call->paymentTransaction);
        $body = ['received' => false, 'message' => $message];
        if ($processed !== null) {
            $body['status'] = $processed['payment_status'];
            $body['orderStatus'] = $processed['order_status'];
            $processed['message'] = $message;
        }

        return $this->completeCall(
            $call,
            $processingStatus,
            $httpStatus,
            $body,
            processed: $processed,
            errorMessage: $auditError ?? $message,
            extra: $extra,
        );
    }

    private function completeCall(
        ChapaWebhookCall $call,
        string $processingStatus,
        int $httpStatus,
        array $body,
        ?array $verification = null,
        ?array $processed = null,
        ?string $errorMessage = null,
        array $extra = [],
    ): JsonResponse {
        $call->refresh();
        $body = array_merge($body, [
            'webhook_id' => $call->id,
            'delivery_count' => $call->delivery_count,
            'processing_status' => $processingStatus,
            'verification' => $verification,
        ], $extra);
        $call->forceFill([
            'processing_status' => $processingStatus,
            'processing_started_at' => null,
            'http_status' => $httpStatus,
            'verification_payload' => $verification,
            'processed_payload' => $processed,
            'response_payload' => $body,
            'error_message' => $errorMessage === null ? null : substr($errorMessage, 0, 2000),
            'processed_at' => now(),
        ])->save();

        return response()->json($body, $httpStatus);
    }

    /** @return array<string, mixed>|null */
    private function processedState(?Order $order, ?PaymentTransaction $transaction): ?array
    {
        if (! $order) {
            return null;
        }

        return [
            'order_id' => $order->id,
            'order_number' => $order->order_number,
            'payment_status' => $order->payment_status->value,
            'order_status' => $order->status->value,
            'transaction_status' => $transaction?->status,
        ];
    }

    private function duplicateResponse(ChapaWebhookCall $call): JsonResponse
    {
        $body = array_merge($call->response_payload ?? [
            'received' => false,
            'message' => 'The original webhook response is unavailable.',
        ], [
            'duplicate' => true,
            'webhook_id' => $call->id,
            'delivery_count' => $call->delivery_count,
            'processing_status' => $call->processing_status,
            'verification' => $call->verification_payload,
        ]);

        return response()->json($body, $call->http_status ?? 200);
    }

    private function processingResponse(ChapaWebhookCall $call, array $extra = []): JsonResponse
    {
        return response()->json(array_merge([
            'received' => true,
            'message' => 'This webhook delivery is already being processed; retry shortly.',
            'webhook_id' => $call->id,
            'delivery_count' => $call->delivery_count,
            'processing_status' => 'processing',
            'verification' => null,
        ], $extra), 202);
    }

    private function replayPaidReceipt(ChapaWebhookCall $call): void
    {
        if ($call->http_status === 200 && $call->processing_status === 'processed'
            && $call->order?->payment_status === PaymentStatus::Paid) {
            app(CustomerMailer::class)->paymentConfirmed($call->order);
        }
    }

    private function isActivelyProcessing(ChapaWebhookCall $call): bool
    {
        $timeout = max(30, (int) config('services.chapa.webhook_processing_timeout', 300));

        return $call->processing_status === 'processing'
            && $call->processing_started_at?->greaterThan(now()->subSeconds($timeout)) === true;
    }

    private function reportPaymentException(PaymentException $exception): void
    {
        if ($exception->httpStatus >= 500 && ! $exception instanceof PaymentVerificationPendingException) {
            report($exception);
        }
    }

    private function ipAddress(Request $request): ?string
    {
        $ip = $request->ip();

        return $ip === null ? null : substr($ip, 0, 45);
    }

    private function userAgent(Request $request): ?string
    {
        $userAgent = $request->userAgent();

        return $userAgent === null ? null : substr($userAgent, 0, 1000);
    }

    private function text(array $payload, string $key, int $maximum = 190): string
    {
        $value = $payload[$key] ?? null;
        if (! is_scalar($value)) {
            return '';
        }

        return substr(trim((string) $value), 0, $maximum);
    }

    private function sanitizeValue(mixed $value, string $key = ''): mixed
    {
        if ($this->isSensitiveKey($key)) {
            return '[redacted]';
        }
        if (is_array($value)) {
            $sanitized = [];
            foreach ($value as $childKey => $childValue) {
                $sanitized[$childKey] = $this->sanitizeValue($childValue, (string) $childKey);
            }

            return $sanitized;
        }
        if (is_string($value) && strlen($value) > 4000) {
            return substr($value, 0, 4000).'…[truncated]';
        }

        return $value;
    }

    private function isSensitiveKey(string $key): bool
    {
        $normalized = strtolower(preg_replace('/[^a-z0-9]/i', '', $key) ?? '');
        if (in_array($normalized, [
            'authorization', 'password', 'secret', 'token', 'signature',
            'chapasignature', 'xchapasignature', 'pin', 'otp', 'ussd',
            'authvalue', 'cardnumber', 'cvv', 'cvc', 'privatekey',
            'secretkey', 'webhooksecret', 'accesstoken', 'refreshtoken',
        ], true)) {
            return true;
        }

        foreach (['password', 'secret', 'signature', 'authvalue', 'cardnumber', 'otpvalue', 'pinvalue'] as $suffix) {
            if (str_ends_with($normalized, $suffix)) {
                return true;
            }
        }

        return false;
    }
}
