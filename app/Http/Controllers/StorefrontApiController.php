<?php

namespace App\Http\Controllers;

use App\Models\Artist;
use App\Services\OrderPricing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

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
            'date' => ['required', 'date_format:Y-m-d', 'after:today'],
        ]);

        return response()->json([
            'artist_id' => $artist->id,
            'date' => $data['date'],
            'available' => $artist->isAvailableOn($data['date']),
        ]);
    }

    public function configurationAvailability(Request $request, Artist $artist, OrderPricing $pricing): JsonResponse
    {
        $data = $this->validateConfiguration($request, [
            'from' => ['required', 'date_format:Y-m-d', 'after:today'],
        ]);
        if ((int) ($data['artist_id'] ?? 0) !== (int) $artist->id) {
            throw ValidationException::withMessages(['artist_id' => 'The artist in the URL must match the exact selected configuration.']);
        }

        // Use a valid reference date for full quote validation. The calendar
        // itself contains every future block, not only this reference date.
        $data['delivery']['date'] = $data['from'];
        $calendar = $pricing->availabilityCalendar($data);

        return response()->json(array_merge([
            'artist_id' => $artist->id,
            'from' => $data['from'],
        ], $calendar));
    }

    public function calculate(Request $request, OrderPricing $pricing): JsonResponse
    {
        $data = $this->validateConfiguration($request);
        $quote = $pricing->quote($data);

        return response()->json([
            'currency' => $quote['currency'],
            'occasion' => [
                'id' => $quote['occasion']->id,
                'slug' => $quote['occasion']->slug,
                'name' => $quote['occasion']->name,
            ],
            'items' => array_map(fn (array $item): array => [
                'product_id' => $item['product']->id,
                'name' => $item['product']->name,
                'quantity' => $item['quantity'],
                'selected_options' => $item['options'],
                'unit_price' => $item['unit_price'],
                'total' => $item['total'],
                'locked' => $item['locked'],
                'package_item_id' => $item['package_item_id'],
            ], $quote['items']),
            'package' => ['id' => $quote['package']->id, 'name' => $quote['package']->name, 'unit_price' => $quote['package_fee']],
            'service_package' => ['id' => $quote['service_package']->id, 'name' => $quote['service_package']->name, 'unit_price' => $quote['service_fee']],
            'artist' => $quote['artist'] ? [
                'id' => $quote['artist']->id, 'name' => $quote['artist']->name, 'unit_price' => $quote['artist_fee'],
                'service_id' => $quote['artist_service']?->id,
                'service_name' => $quote['artist_service']?->name,
                'service_reference' => $quote['artist_service']?->slug,
            ] : null,
            'subtotal' => $quote['subtotal'],
            'package_fee' => $quote['package_fee'],
            'service_fee' => $quote['service_fee'],
            'artist_fee' => $quote['artist_fee'],
            'delivery_fee' => $quote['delivery_fee'],
            'bundle_delivery_fee' => $quote['bundle_delivery_fee'],
            'service_delivery_fee' => $quote['service_delivery_fee'],
            'total' => $quote['total'],
        ]);
    }

    /** @param array<string, mixed> $additionalRules */
    private function validateConfiguration(Request $request, array $additionalRules = []): array
    {
        $this->rejectLegacyFields($request);

        return $request->validate(array_merge([
            'currency' => ['required', 'in:ETB,USD'],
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
            // Blank IDs/names use the selected tier's active default when offered.
            'artist_service' => ['nullable', 'string', 'max:190'],
            'delivery' => ['required_with:artist_id', 'nullable', 'array'],
            'delivery.date' => ['required_with:artist_id', 'nullable', 'date_format:Y-m-d', 'after:today'],
        ], $additionalRules));
    }

    private function rejectLegacyFields(Request $request): void
    {
        foreach (OrderPricing::LEGACY_PAYLOAD_FIELDS as $field) {
            if ($request->exists($field)) {
                throw ValidationException::withMessages([$field => 'Legacy package, tier, occasion, and paid add-on fields are not accepted.']);
            }
        }
    }
}
