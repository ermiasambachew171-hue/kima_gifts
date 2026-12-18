<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CustomerFeedbackController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'order_number' => ['required', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:190'],
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['required', 'string', 'max:2000'],
        ]);
        $query = Order::query()->where('order_number', $data['order_number']);

        if ($request->user()) {
            $query->where('user_id', $request->user()->id);
        } else {
            if (blank($data['email'] ?? null)) {
                throw ValidationException::withMessages(['email' => 'Enter the email used at checkout.']);
            }
            $query->whereRaw('LOWER(buyer_email) = ?', [strtolower($data['email'])]);
        }

        $order = $query->first();
        if (! $order || $order->status !== OrderStatus::Completed) {
            throw ValidationException::withMessages(['order_number' => 'Feedback is available after your order is completed.']);
        }

        $order->feedback()->updateOrCreate([], [
            'product_quality_rating' => $data['rating'],
            'gift_presentation_rating' => $data['rating'],
            'delivery_service_rating' => $data['rating'],
            'surprise_experience_rating' => $data['rating'],
            'artist_participation_rating' => $order->artist_id ? $data['rating'] : null,
            'overall_rating' => $data['rating'],
            'comment' => $data['comment'],
        ]);

        return back()->with('success', 'Thank you for sharing your experience.');
    }
}
