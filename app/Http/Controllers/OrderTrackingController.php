<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Support\StorefrontData;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class OrderTrackingController extends Controller
{
    public function show(Request $request): Response
    {
        $orderNumber = $request->input('order_number', $request->input('order'));
        if (blank($orderNumber)) {
            return Inertia::render('TrackOrder');
        }

        $data = $request->validate([
            'order_number' => ['nullable', 'string', 'max:40'],
            'order' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:190'],
        ]);
        $query = Order::query()->with(['package', 'artist', 'histories'])
            ->where('order_number', $orderNumber);

        if ($request->user()) {
            $query->where('user_id', $request->user()->id);
        } else {
            if (blank($data['email'] ?? null)) {
                throw ValidationException::withMessages(['email' => 'Enter the email used at checkout.']);
            }
            $query->whereRaw('LOWER(buyer_email) = ?', [strtolower($data['email'])]);
        }

        $order = $query->first();
        if (! $order) {
            throw ValidationException::withMessages([
                'order_number' => 'We could not find an order matching those details.',
            ]);
        }

        return Inertia::render('TrackOrder', [
            'trackingOrder' => StorefrontData::trackingOrder($order),
        ]);
    }
}
