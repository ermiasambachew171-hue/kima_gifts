<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Support\OrderAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CustomerFeedbackController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $this->submit($request);

        return back()->with('success', 'Thank you for sharing your experience.');
    }

    public function storeJson(Request $request, string $orderNumber): JsonResponse
    {
        $request->merge(['order_number' => $orderNumber]);
        $order = $this->submit($request);

        return response()->json([
            'message' => 'Thank you for sharing your experience.',
            'order_number' => $order->order_number,
        ]);
    }

    private function submit(Request $request): Order
    {
        $data = $request->validate([
            'order_number' => ['required', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:32'],
            'rating' => ['required_without_all:product_quality_rating,gift_presentation_rating,delivery_service_rating,surprise_experience_rating,overall_rating', 'nullable', 'integer', 'between:1,5'],
            'product_quality_rating' => ['nullable', 'integer', 'between:1,5'],
            'gift_presentation_rating' => ['nullable', 'integer', 'between:1,5'],
            'delivery_service_rating' => ['nullable', 'integer', 'between:1,5'],
            'surprise_experience_rating' => ['nullable', 'integer', 'between:1,5'],
            'artist_participation_rating' => ['nullable', 'integer', 'between:1,5'],
            'overall_rating' => ['nullable', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:2000'],
        ]);
        $order = Order::query()->where('order_number', $data['order_number'])->first();

        if (! $order || ! OrderAccess::allows($request, $order, $data['email'] ?? null, $data['phone'] ?? null)) {
            throw ValidationException::withMessages(['order_number' => 'We could not verify this order.']);
        }
        if ($order->status !== OrderStatus::Completed) {
            throw ValidationException::withMessages(['order_number' => 'Feedback is available after your order is completed.']);
        }

        $overall = (int) ($data['overall_rating'] ?? $data['rating'] ?? 0);
        $rating = static fn (string $key): int => (int) ($data[$key] ?? $data['rating'] ?? $overall);
        if ($overall < 1) {
            throw ValidationException::withMessages(['overall_rating' => 'An overall rating is required.']);
        }
        $order->feedback()->updateOrCreate([], [
            'product_quality_rating' => $rating('product_quality_rating'),
            'gift_presentation_rating' => $rating('gift_presentation_rating'),
            'delivery_service_rating' => $rating('delivery_service_rating'),
            'surprise_experience_rating' => $rating('surprise_experience_rating'),
            'artist_participation_rating' => $order->artist_id ? ($data['artist_participation_rating'] ?? $data['rating'] ?? $overall) : null,
            'overall_rating' => $overall,
            'comment' => $data['comment'] ?? null,
        ]);

        return $order;
    }
}
