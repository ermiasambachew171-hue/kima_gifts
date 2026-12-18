<?php

namespace App\Http\Controllers;

use App\Exceptions\PaymentException;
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
        try {
            $order = $chapa->verifyAndRecord($this->reference($request));
            OrderAccess::grant($request, $order);
            if ($order->payment_status->value === 'paid') {
                $request->session()->put('kima_clear_cart', true);

                return redirect()->route('orders.track', ['order' => $order->order_number])
                    ->with('success', 'Payment verified. Your Kima order is confirmed.');
            }

            return redirect()->route('orders.track', ['order' => $order->order_number])
                ->with('error', 'Payment has not been confirmed. You can retry securely from the tracking page.');
        } catch (PaymentException $exception) {
            Log::warning('Chapa return verification failed', ['message' => $exception->getMessage()]);

            return redirect()->route('orders.track')
                ->with('error', 'We could not verify this payment. No order has been marked as paid; please contact support if money was deducted.');
        }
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

        try {
            return Inertia::location($chapa->initialize($order));
        } catch (PaymentException $exception) {
            report($exception);
            throw ValidationException::withMessages(['order_number' => $exception->getMessage()]);
        }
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

    private function reference(Request $request): string
    {
        $reference = $request->query('trx_ref', $request->query('tx_ref', $request->query('reference')));
        if (! is_string($reference) || blank($reference)) {
            throw new PaymentException('A transaction reference is required.', 422);
        }

        return $reference;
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
        if ($exception->httpStatus >= 500) {
            report($exception);
        }

        return response()->json(['received' => false, 'message' => $exception->getMessage()], $exception->httpStatus);
    }
}
