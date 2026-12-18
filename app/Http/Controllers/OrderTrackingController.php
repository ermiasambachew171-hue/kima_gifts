<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Support\OrderAccess;
use App\Support\StorefrontData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class OrderTrackingController extends Controller
{
    public function show(Request $request): Response
    {
        if (blank($request->input('order_number', $request->input('order')))) {
            return Inertia::render('TrackOrder');
        }

        $order = $this->authorizedOrder($request);
        OrderAccess::grant($request, $order);

        return Inertia::render('TrackOrder', [
            'trackingOrder' => StorefrontData::trackingOrder($order),
        ]);
    }

    public function json(Request $request): JsonResponse
    {
        $order = $this->authorizedOrder($request);

        return response()->json([
            'order' => StorefrontData::trackingOrder($order, false),
        ]);
    }

    private function authorizedOrder(Request $request): Order
    {
        $data = $request->validate([
            'order_number' => ['required_without:order', 'nullable', 'string', 'max:40'],
            'order' => ['required_without:order_number', 'nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:32'],
        ]);
        $orderNumber = $data['order_number'] ?? $data['order'] ?? null;
        $order = Order::query()->with(['package', 'artist', 'histories'])
            ->where('order_number', $orderNumber)->first();

        if (! $order || ! OrderAccess::allows($request, $order, $data['email'] ?? null, $data['phone'] ?? null)) {
            throw ValidationException::withMessages([
                'order_number' => 'We could not find an order matching those details.',
            ]);
        }

        return $order;
    }
}
