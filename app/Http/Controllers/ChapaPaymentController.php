<?php

namespace App\Http\Controllers;

use App\Exceptions\PaymentException;
use App\Exceptions\PaymentVerificationPendingException;
use App\Models\ChapaWebhookCall;
use App\Models\Order;
use App\Services\ChapaService;
use App\Services\ChapaWebhookService;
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
            $result = $chapa->verifyAndRecordWithDetails((string) $order->chapa_tx_ref, refreshPaid: true);
        } catch (PaymentException $exception) {
            return $this->paymentError($exception, [
                'verification' => null,
                'webhook' => $this->webhookSummary($order),
            ]);
        }

        $order = $result['order'];
        $exception = $result['error'];
        $context = [
            'verification' => $result['verification'],
            'webhook' => $this->webhookSummary($order),
        ];
        if ($exception instanceof PaymentVerificationPendingException) {
            return response()->json(array_merge([
                'status' => 'pending',
                'paid' => false,
                'message' => $exception->getMessage(),
            ], $context), 202);
        }
        if ($exception instanceof PaymentException) {
            return $this->paymentError($exception, $context);
        }

        OrderAccess::grant($request, $order);
        if ($order->payment_status->value === 'paid') {
            $request->session()->put('kima_clear_cart', true);
            $request->session()->put('kima_clear_cart_order', $order->order_number);
        }

        return response()->json(array_merge([
            'status' => $order->payment_status->value,
            'paid' => $order->payment_status->value === 'paid',
            'orderStatus' => $order->status->value,
            'message' => $order->payment_status->value === 'paid'
                ? 'Payment verified. Your Kima order is confirmed.'
                : 'Payment has not been confirmed yet. No order has been marked as paid.',
        ], $context));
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

    public function webhook(Request $request, ChapaWebhookService $webhooks): JsonResponse
    {
        return $webhooks->handle($request);
    }

    /** @return array<string, mixed> */
    private function webhookSummary(Order $order): array
    {
        $call = ChapaWebhookCall::query()
            ->where('order_id', $order->id)
            ->where('signature_valid', true)
            ->orderByDesc('last_received_at')
            ->orderByDesc('id')
            ->first();
        if (! $call) {
            return ['received' => false];
        }

        return [
            'received' => true,
            'event' => $call->event,
            'provider_status' => $call->provider_status,
            'processing_status' => $call->processing_status,
            'http_status' => $call->http_status,
            'delivery_count' => $call->delivery_count,
            'first_received_at' => $call->first_received_at?->toISOString(),
            'last_received_at' => $call->last_received_at?->toISOString(),
            'processed_at' => $call->processed_at?->toISOString(),
        ];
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

    private function paymentError(PaymentException $exception, array $context = []): JsonResponse
    {
        if ($exception->httpStatus >= 500 && ! $exception instanceof PaymentVerificationPendingException) {
            report($exception);
        }

        return response()->json(array_merge([
            'received' => false,
            'message' => $exception->getMessage(),
        ], $context), $exception->httpStatus);
    }
}
