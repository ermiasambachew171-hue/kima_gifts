<?php

namespace App\Http\Controllers;

use App\Services\OrderPricing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CheckoutController extends Controller
{
    public function store(Request $request, OrderPricing $pricing): RedirectResponse
    {
        $data = $request->validate([
            'buyer_mode' => ['required', 'in:local,diaspora'],
            'currency' => ['required', 'in:ETB,USD'],
            'buyer' => ['required', 'array'],
            'buyer.name' => ['required', 'string', 'max:120'],
            'buyer.email' => ['required', 'email', 'max:190'],
            'buyer.phone' => ['required', 'string', 'max:32'],
            'buyer.country' => ['required', 'string', 'max:80'],
            'buyer.city' => ['nullable', 'string', 'max:100'],
            'recipient' => ['required', 'array'],
            'recipient.name' => ['required', 'string', 'max:120'],
            'recipient.email' => ['nullable', 'email', 'max:190'],
            'recipient.phone' => ['required', 'string', 'max:32'],
            'recipient.alternate_phone' => ['nullable', 'string', 'max:32'],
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
            'occasion' => ['nullable', 'string', 'max:60'],
            'is_anonymous' => ['nullable', 'boolean'],
            'items' => ['nullable', 'array', 'max:50'],
            'items.*.product_id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:50'],
            'items.*.options' => ['nullable', 'array'],
            'package_slug' => ['nullable', 'string', 'max:190'],
            'addon_ids' => ['nullable', 'array', 'max:20'],
            'addon_ids.*' => ['integer', 'distinct'],
            'artist_id' => ['nullable', 'integer'],
        ]);

        $order = $pricing->place($data, $request->user()?->id);

        return redirect()->route('orders.track', [
            'order_number' => $order->order_number,
            'email' => $order->buyer_email,
        ])->with('success', 'Order received. Please complete payment to confirm your surprise.');
    }
}
