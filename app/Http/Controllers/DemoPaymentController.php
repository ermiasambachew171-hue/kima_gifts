<?php

namespace App\Http\Controllers;

use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Services\DemoPaymentService;
use App\Support\OrderAccess;
use App\Support\StorefrontData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class DemoPaymentController extends Controller
{
    public function show(Request $request, Order $order, DemoPaymentService $demo): Response
    {
        $demo->requireAvailable();
        abort_unless($order->payment_gateway === 'demo', 404);
        $this->authorize($request, $order);

        return Inertia::render('DemoPayment', [
            'demoOrder' => StorefrontData::demoPaymentOrder($order),
        ]);
    }

    public function simulate(Request $request, Order $order, DemoPaymentService $demo): RedirectResponse
    {
        $demo->requireAvailable();
        abort_unless($order->payment_gateway === 'demo', 404);
        $this->authorize($request, $order);
        $data = $request->validate(['outcome' => ['required', 'in:success,failed']]);
        $order = $demo->simulate($order, $data['outcome']);

        if ($order->payment_status === PaymentStatus::Paid) {
            OrderAccess::grant($request, $order);
            $request->session()->put('kima_clear_cart', true);
            $request->session()->put('kima_clear_cart_order', $order->order_number);

            return redirect()->route('orders.track', ['order' => $order->order_number])
                ->with('success', 'Local demo payment recorded. No money moved and no real order was placed.');
        }

        return redirect()->route('payment.demo.show', $order)
            ->with('error', 'The local demo payment was declined. No money moved; you can try another simulated outcome.');
    }

    public function retry(Request $request, DemoPaymentService $demo): RedirectResponse
    {
        $demo->requireAvailable();
        $data = $request->validate([
            'order_number' => ['required', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:32'],
        ]);
        $order = Order::query()->where('order_number', $data['order_number'])->first();
        abort_unless($order && $order->payment_gateway === 'demo', 404);
        if (! OrderAccess::allows($request, $order, $data['email'] ?? null, $data['phone'] ?? null)) {
            throw ValidationException::withMessages(['order_number' => 'We could not verify this demo order.']);
        }
        OrderAccess::grant($request, $order);

        return redirect()->route('payment.demo.show', $order);
    }

    private function authorize(Request $request, Order $order): void
    {
        $data = $request->validate([
            'email' => ['nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:32'],
        ]);
        if (! OrderAccess::allows($request, $order, $data['email'] ?? null, $data['phone'] ?? null)) {
            throw ValidationException::withMessages(['order_number' => 'Verify this order from the tracking page before using the demo simulator.']);
        }
        OrderAccess::grant($request, $order);
    }

}
