<?php

namespace App\Http\Controllers;

use App\Exceptions\PaymentException;
use App\Exceptions\PaymentVerificationPendingException;
use App\Models\Order;
use App\Services\ChapaService;
use App\Support\OrderAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class ChapaPaymentController extends Controller
{
    public function callback(Request $request, ChapaService $chapa): JsonResponse
    {
        try {
            $order = $chapa->verifyAndRecord($this->reference($request));

            return response()->json(['received' => true, 'status' => $order->payment_status->value]);
        } catch (PaymentException $exception) {
            return $this->paymentError($exception);
        }
    }

    public function returnUrl(Request $request, ChapaService $chapa): RedirectResponse
    {
        $order = null;

        try {
            $reference = $this->reference($request);
            $order = $this->orderForReference($reference);
            // Do not let any signed-in user trigger verification for somebody
            // else's account-owned transaction by guessing its reference.
            if ($order?->user_id && ! OrderAccess::allows($request, $order)) {
                return redirect()->route('orders.track')
                    ->with('error', 'We could not verify this payment for your account. Check the order number or contact support.');
            }
            $order = $chapa->verifyAndRecord($reference);
            if (! OrderAccess::allows($request, $order)) {
                return redirect()->route('orders.track')
                    ->with('success', 'Chapa verification completed. Enter your order number and checkout email or phone to view the verified status.');
            }

            OrderAccess::grant($request, $order);
            if ($order->payment_status->value === 'paid') {
                $request->session()->put('kima_clear_cart', true);
                $request->session()->put('kima_clear_cart_order', $order->order_number);

                return redirect()->route('orders.track', ['order' => $order->order_number])
                    ->with('success', 'Payment verified. Your Kima order is confirmed.');
            }

            return redirect()->route('orders.track', ['order' => $order->order_number])
                ->with('error', 'Payment has not been confirmed. Your order is saved; check its status again or retry securely from the tracking page.');
        } catch (PaymentVerificationPendingException $exception) {
            Log::info('Chapa return arrived before verification was available', ['order_id' => $order?->id]);

            return $this->pendingRedirect($request, $order, $exception->getMessage());
        } catch (PaymentException $exception) {
            Log::warning('Chapa return verification failed', ['message' => $exception->getMessage(), 'order_id' => $order?->id]);
            if ($order && OrderAccess::allows($request, $order)) {
                OrderAccess::grant($request, $order);

                return redirect()->route('orders.track', ['order' => $order->order_number])
                    ->with('error', 'We could not verify this payment. No order has been marked as paid. Your order is saved; use Check payment status or contact support if money was deducted.');
            }

            return redirect()->route('orders.track')
                ->with('error', 'We could not verify this payment. No order has been marked as paid. Enter your order number and checkout email or phone to check its status, or contact support if money was deducted.');
        }
    }

    public function verify(Request $request, ChapaService $chapa): JsonResponse
    {
        $data = $request->validate([
            'order_number' => ['required', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:32'],
        ]);
        $order = Order::query()->where('order_number', $data['order_number'])->first();
        if (! $order || ! OrderAccess::allows($request, $order, $data['email'] ?? null, $data['phone'] ?? null)) {
            throw ValidationException::withMessages(['order_number' => 'We could not verify this order.']);
        }
        if ($order->payment_gateway !== 'chapa') {
            throw ValidationException::withMessages(['order_number' => 'This order does not use Chapa payment verification.']);
        }

        try {
            $order = $chapa->verifyAndRecord((string) $order->chapa_tx_ref);
        } catch (PaymentVerificationPendingException $exception) {
            return response()->json([
                'status' => 'pending',
                'paid' => false,
                'message' => $exception->getMessage(),
            ], 202);
        } catch (PaymentException $exception) {
            return $this->paymentError($exception);
        }

        OrderAccess::grant($request, $order);
        if ($order->payment_status->value === 'paid') {
            $request->session()->put('kima_clear_cart', true);
            $request->session()->put('kima_clear_cart_order', $order->order_number);
        }

        return response()->json([
            'status' => $order->payment_status->value,
            'paid' => $order->payment_status->value === 'paid',
            'orderStatus' => $order->status->value,
            'message' => $order->payment_status->value === 'paid'
                ? 'Payment verified. Your Kima order is confirmed.'
                : 'Payment has not been confirmed yet. No order has been marked as paid.',
        ]);
    }

    public function retry(Request $request, ChapaService $chapa)
    {
        $data = $request->validate([
            'order_number' => ['required', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:32'],
        ]);
        $order = Order::query()->where('order_number', $data['order_number'])->first();
        if (! $order || ! OrderAccess::allows($request, $order, $data['email'] ?? null, $data['phone'] ?? null)) {
            throw ValidationException::withMessages(['order_number' => 'We could not verify this order.']);
        }

        if ($order->payment_gateway !== 'chapa') {
            throw ValidationException::withMessages(['order_number' => 'This order does not use Chapa payment retry.']);
        }
        if ($order->payment_status->value === 'paid') {
            return $this->paidRetryRedirect($request, $order);
        }

        $latest = $order->paymentTransactions()->latest('id')->first();
        if ($latest && in_array($latest->status, ['pending', 'initialized'], true)) {
            try {
                // A retry is also a reconciliation point. Never create a new
                // intent until the existing attempt has an authoritative result.
                $order = $chapa->verifyAndRecord($latest->tx_ref);
            } catch (PaymentVerificationPendingException $exception) {
                throw ValidationException::withMessages([
                    'order_number' => $exception->getMessage().' Use Check payment status again before retrying.',
                ]);
            } catch (PaymentException $exception) {
                report($exception);
                throw ValidationException::withMessages(['order_number' => $exception->getMessage()]);
            }
            if ($order->payment_status->value === 'paid') {
                return $this->paidRetryRedirect($request, $order);
            }
        }

        try {
            // Initialized attempts reuse their hosted URL; pending attempts are
            // rejected; only verified failed/cancelled attempts create a new one.
            return Inertia::location($chapa->initialize($order->fresh()));
        } catch (PaymentException $exception) {
            report($exception);
            throw ValidationException::withMessages(['order_number' => $exception->getMessage()]);
        }
    }

    private function paidRetryRedirect(Request $request, Order $order): RedirectResponse
    {
        OrderAccess::grant($request, $order);
        $request->session()->put('kima_clear_cart', true);
        $request->session()->put('kima_clear_cart_order', $order->order_number);

        return redirect()->route('orders.track', ['order' => $order->order_number])
            ->with('success', 'Payment was already verified. No new payment was started; check the current tracking status.');
    }

    public function webhook(Request $request, ChapaService $chapa): JsonResponse
    {
        $secret = (string) config('services.chapa.webhook_secret');
        if ($secret === '') {
            return response()->json(['message' => 'Webhook is not configured.'], 503);
        }
        if (! $this->validSignature($request, $secret)) {
            return response()->json(['message' => 'Invalid webhook signature.'], 401);
        }

        $webhookType = $request->input('webhook_type');
        if (is_string($webhookType) && $webhookType !== '') {
            if ($webhookType === 'payout') {
                return response()->json(['received' => true, 'ignored' => true]);
            }
            if ($webhookType !== 'payment') {
                return response()->json(['message' => 'This Chapa webhook resource requires manual reconciliation.'], 422);
            }

            return $this->v2PaymentWebhook($request, $chapa);
        }

        $event = $request->string('event')->toString();
        if (str_starts_with($event, 'payout.')) {
            return response()->json(['received' => true, 'ignored' => true]);
        }
        if (! in_array($event, ['charge.success', 'charge.refunded', 'charge.reversed', 'charge.failed/cancelled'], true)) {
            return response()->json(['message' => 'A supported charge event is required.'], 422);
        }

        $txRef = $request->input('tx_ref');
        if (! is_string($txRef) || blank($txRef)) {
            return response()->json(['message' => 'A transaction reference is required.'], 422);
        }

        try {
            $order = $chapa->verifyAndRecord($txRef, $event);

            return response()->json(['received' => true, 'status' => $order->payment_status->value]);
        } catch (PaymentException $exception) {
            return $this->paymentError($exception);
        }
    }

    private function v2PaymentWebhook(Request $request, ChapaService $chapa): JsonResponse
    {
        $events = [
            'payment.success' => 'success',
            'payment.failed' => 'failed',
            'payment.cancelled' => 'cancelled',
            'payment.incomplete' => 'incomplete',
            'payment.auth_needed' => 'auth_needed',
            'payment.blocked' => 'blocked',
        ];
        $event = $request->string('event')->toString();
        if (! isset($events[$event])) {
            return response()->json(['message' => 'A supported payment event is required.'], 422);
        }
        $status = $request->input('status');
        if (! is_string($status) || ! hash_equals($events[$event], strtolower($status))) {
            return response()->json(['message' => 'The payment event and status disagree.'], 422);
        }
        $mode = $request->input('mode');
        if ($mode !== null && (! is_scalar($mode)
            || ! hash_equals(strtolower((string) config('services.chapa.mode')), strtolower((string) $mode)))) {
            return response()->json(['message' => 'The webhook environment does not match this store.'], 422);
        }
        $reference = $request->input('merchant_reference');
        if (! is_string($reference) || blank($reference)) {
            return response()->json(['message' => 'A merchant reference is required.'], 422);
        }

        try {
            // The authenticated event is only a signal. Verification below is
            // still required before any order can be marked as paid.
            $order = $chapa->verifyAndRecord($reference, $event);

            return response()->json(['received' => true, 'status' => $order->payment_status->value]);
        } catch (PaymentException $exception) {
            return $this->paymentError($exception);
        }
    }

    private function reference(Request $request): string
    {
        $reference = $request->query('trx_ref', $request->query('tx_ref', $request->query('reference')));
        if (! is_string($reference) || blank($reference)) {
            throw new PaymentException('A transaction reference is required.', 422);
        }

        return $reference;
    }

    private function orderForReference(string $reference): ?Order
    {
        return Order::query()->where('chapa_tx_ref', $reference)
            ->orWhere('chapa_reference', $reference)
            ->orWhereHas('paymentTransactions', fn ($query) => $query
                ->where('tx_ref', $reference)
                ->orWhere('chapa_reference', $reference))
            ->first();
    }

    private function pendingRedirect(Request $request, ?Order $order, string $message): RedirectResponse
    {
        if ($order && OrderAccess::allows($request, $order)) {
            OrderAccess::grant($request, $order);

            return redirect()->route('orders.track', ['order' => $order->order_number, 'payment_check' => 1])
                ->with('error', $message);
        }

        return redirect()->route('orders.track')
            ->with('error', $message.' Enter your order number and checkout email or phone to check again.');
    }

    private function validSignature(Request $request, string $secret): bool
    {
        $chapaSignature = $request->header('chapa-signature');
        $payloadSignature = $request->header('x-chapa-signature');
        $expectedChapa = hash_hmac('sha256', $secret, $secret);
        $expectedPayload = hash_hmac('sha256', $request->getContent(), $secret);

        return (is_string($chapaSignature) && hash_equals($expectedChapa, $chapaSignature))
            || (is_string($payloadSignature) && hash_equals($expectedPayload, $payloadSignature));
    }

    private function paymentError(PaymentException $exception): JsonResponse
    {
        if ($exception->httpStatus >= 500 && ! $exception instanceof PaymentVerificationPendingException) {
            report($exception);
        }

        return response()->json(['received' => false, 'message' => $exception->getMessage()], $exception->httpStatus);
    }
}
