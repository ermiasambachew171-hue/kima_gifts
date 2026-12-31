<?php

namespace App\Http\Controllers;

use App\Enums\PaymentStatus;
use App\Exceptions\PaymentException;
use App\Models\Order;
use App\Rules\ValidPhoneNumber;
use App\Services\ChapaService;
use App\Services\CustomerMailer;
use App\Services\DemoPaymentService;
use App\Services\OrderPricing;
use App\Support\OrderAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class CheckoutController extends Controller
{
    public function store(Request $request, OrderPricing $pricing, ChapaService $chapa, DemoPaymentService $demo)
    {
        $paymentGateway = $demo->available() ? 'demo' : 'chapa';
        $order = $this->placeOrder($request, $pricing, $paymentGateway);
        OrderAccess::grant($request, $order);
        if ($order->payment_status === PaymentStatus::Paid) {
            $request->session()->put('kima_clear_cart', true);
            $request->session()->put('kima_clear_cart_order', $order->order_number);

            return redirect()->route('orders.track', ['order' => $order->order_number])
                ->with('success', 'This order is already paid. No new payment was started.');
        }

        if ($paymentGateway === 'demo') {
            return redirect()->route('payment.demo.show', $order);
        }

        try {
            return Inertia::location($chapa->initialize($order));
        } catch (PaymentException $exception) {
            report($exception);
            throw ValidationException::withMessages(['checkout' => $exception->getMessage()]);
        }
    }

    public function storeJson(Request $request, OrderPricing $pricing, ChapaService $chapa, DemoPaymentService $demo): JsonResponse
    {
        $paymentGateway = $demo->available() ? 'demo' : 'chapa';
        $order = $this->placeOrder($request, $pricing, $paymentGateway);
        OrderAccess::grant($request, $order);
        if ($order->payment_status === PaymentStatus::Paid) {
            $request->session()->put('kima_clear_cart', true);
            $request->session()->put('kima_clear_cart_order', $order->order_number);

            return response()->json($this->payload($order, null));
        }

        if ($paymentGateway === 'demo') {
            return response()->json($this->payload($order->fresh(), route('payment.demo.show', $order)), 201);
        }

        try {
            $checkoutUrl = $chapa->initialize($order);

            return response()->json($this->payload($order->fresh(), $checkoutUrl), 201);
        } catch (PaymentException $exception) {
            report($exception);

            return response()->json([
                'message' => $exception->getMessage(),
                'order_number' => $order->order_number,
            ], $exception->httpStatus);
        }
    }

    private function placeOrder(Request $request, OrderPricing $pricing, string $paymentGateway): Order
    {
        $user = $request->user();
        abort_unless($user && $user->is_active, 403);

        $order = $pricing->place($this->validatedData($request), $user->id, $paymentGateway);
        if ($order->wasRecentlyCreated) {
            // CustomerMailer contains transport failures so the saved order can
            // still proceed to payment. Replays reuse the order without mail.
            app(CustomerMailer::class)->orderReceived($order);
        }

        return $order;
    }

    /** @return array<string, mixed> */
    private function validatedData(Request $request): array
    {
        $user = $request->user();
        abort_unless($user && $user->is_active, 403);
        $this->rejectLegacyFields($request);
        $data = $request->validate([
            'checkout_key' => ['required', 'uuid'],
            'buyer_mode' => ['required', 'in:local,diaspora'],
            'currency' => ['required', 'in:ETB,USD'],
            'buyer' => ['required', 'array'],
            'buyer.name' => ['required', 'string', 'max:120'],
            'buyer.email' => ['required', 'email', 'max:190'],
            'buyer.phone' => ['required', 'string', 'max:32', new ValidPhoneNumber],
            'buyer.country' => ['required', 'string', 'max:80'],
            'buyer.city' => ['nullable', 'string', 'max:100'],
            'recipient' => ['required', 'array'],
            'recipient.name' => ['required', 'string', 'max:120'],
            'recipient.email' => ['nullable', 'email', 'max:190'],
            'recipient.phone' => ['required', 'string', 'max:32', new ValidPhoneNumber],
            'recipient.alternate_phone' => ['nullable', 'string', 'max:32', new ValidPhoneNumber],
            'recipient.save' => ['nullable', 'boolean'],
            'delivery' => ['required', 'array'],
            'delivery.city' => ['required', 'string', 'max:100'],
            'delivery.sub_city' => ['nullable', 'string', 'max:100'],
            'delivery.address' => ['required', 'string', 'max:1000'],
            'delivery.landmark' => ['nullable', 'string', 'max:255'],
            'delivery.date' => ['required', 'date', 'after:today'],
            'delivery.time_window' => ['required', 'string', 'max:50'],
            'delivery.instructions' => ['nullable', 'string', 'max:1000'],
            'gift_message' => ['nullable', 'string', 'max:500'],
            'is_anonymous' => ['nullable', 'boolean'],
            'items' => ['nullable', 'array', 'max:50'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:50'],
            'items.*.options' => ['nullable', 'array'],
            'checkout_mode' => ['required', 'in:occasion_bundle'],
            'package_slug' => ['required', 'string', 'max:190'],
            'service_package_slug' => ['required', 'string', 'max:190'],
            'occasion_slug' => ['required', 'string', 'max:190'],
            'artist_id' => ['nullable', 'integer'],
            'artist_service_id' => ['nullable', 'integer'],
            // OrderPricing resolves blank references from the tier default.
            'artist_service' => ['nullable', 'string', 'max:190'],
        ]);

        $expectedCurrency = $data['buyer_mode'] === 'local' ? 'ETB' : 'USD';
        if (! hash_equals($expectedCurrency, $data['currency'])) {
            throw ValidationException::withMessages([
                'currency' => $data['buyer_mode'] === 'local'
                    ? 'Local checkout must use ETB.'
                    : 'Diaspora checkout must use USD.',
            ]);
        }

        if (! hash_equals(strtolower($user->email), strtolower($data['buyer']['email']))) {
            throw ValidationException::withMessages([
                'buyer.email' => 'The buyer email must match your signed-in Kima account.',
            ]);
        }
        $data['buyer']['name'] = $user->name;
        $data['buyer']['email'] = strtolower($user->email);

        return $data;
    }

    private function rejectLegacyFields(Request $request): void
    {
        foreach (OrderPricing::LEGACY_PAYLOAD_FIELDS as $field) {
            if ($request->exists($field)) {
                throw ValidationException::withMessages([$field => 'Legacy package, tier, occasion, and paid add-on fields are not accepted.']);
            }
        }
    }

    /** @return array<string, mixed> */
    private function payload(Order $order, ?string $checkoutUrl): array
    {
        return [
            'order_number' => $order->order_number,
            'payment_mode' => $order->payment_gateway,
            'checkout_url' => $checkoutUrl,
            'payment_status' => $order->payment_status->value,
            'currency' => $order->currency,
            'total' => (float) $order->total_amount,
        ];
    }
}
