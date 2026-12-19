<?php

namespace App\Http\Controllers;

use App\Models\Artist;
use App\Services\OrderPricing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StorefrontApiController extends Controller
{
    public function currency(Request $request): JsonResponse
    {
        $data = $request->validate(['currency' => ['required', 'in:ETB,USD']]);
        $request->session()->put('currency', $data['currency']);

        return response()->json(['currency' => $data['currency']]);
    }

    public function availability(Request $request, Artist $artist): JsonResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
        ]);

        return response()->json([
            'artist_id' => $artist->id,
            'date' => $data['date'],
            'available' => $artist->isAvailableOn($data['date']),
        ]);
    }

    public function calculate(Request $request, OrderPricing $pricing): JsonResponse
    {
        $data = $request->validate([
            'currency' => ['required', 'in:ETB,USD'],
            'items' => ['nullable', 'array', 'max:50'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:50'],
            'items.*.options' => ['nullable', 'array'],
            'package_slug' => ['nullable', 'string', 'max:190'],
            'occasion_slug' => ['nullable', 'string', 'max:190'],
            'addon_ids' => ['nullable', 'array', 'max:20'],
            'addon_ids.*' => ['integer', 'distinct'],
            'artist_id' => ['nullable', 'integer'],
            'artist_service' => ['required_with:artist_id', 'nullable', 'string', 'max:190'],
            'delivery' => ['required_with:artist_id', 'nullable', 'array'],
            'delivery.date' => ['required_with:artist_id', 'nullable', 'date', 'after:today'],
        ]);
        $quote = $pricing->quote($data);

        return response()->json([
            'currency' => $quote['currency'],
            'items' => array_map(fn (array $item): array => [
                'product_id' => $item['product']->id,
                'name' => $item['product']->name,
                'quantity' => $item['quantity'],
                'selected_options' => $item['options'],
                'unit_price' => $item['unit_price'],
                'total' => $item['total'],
            ], $quote['items']),
            'package' => $quote['package'] ? ['id' => $quote['package']->id, 'name' => $quote['package']->name, 'unit_price' => $quote['package_fee']] : null,
            'artist' => $quote['artist'] ? ['id' => $quote['artist']->id, 'name' => $quote['artist']->name, 'unit_price' => $quote['artist_fee']] : null,
            'addons' => $quote['addons']->map(fn ($addon): array => [
                'id' => $addon->id,
                'name' => $addon->name,
                'unit_price' => (float) ($quote['currency'] === 'USD' ? $addon->price_usd : $addon->price_etb),
            ])->values(),
            'subtotal' => $quote['subtotal'],
            'package_fee' => $quote['package_fee'],
            'artist_fee' => $quote['artist_fee'],
            'addons_fee' => $quote['addons_fee'],
            'delivery_fee' => $quote['delivery_fee'],
            'total' => $quote['total'],
        ]);
    }
}
