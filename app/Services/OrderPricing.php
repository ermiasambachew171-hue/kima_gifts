<?php

namespace App\Services;

use App\Enums\ArtistBookingStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Artist;
use App\Models\Occasion;
use App\Models\Order;
use App\Models\PackageAddon;
use App\Models\Product;
use App\Models\SurprisePackage;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrderPricing
{
    public function place(array $data, ?int $userId, string $paymentGateway = 'chapa'): Order
    {
        if (! in_array($paymentGateway, ['chapa', 'demo'], true)) {
            throw ValidationException::withMessages(['checkout' => 'Unsupported payment flow.']);
        }
        // Keep the original Chapa idempotency hash compatible while preventing
        // a demo checkout key from being reused for a real payment attempt.
        if ($paymentGateway === 'demo') {
            $data['payment_gateway'] = 'demo';
        }

        $expectedCurrency = match ($data['buyer_mode'] ?? null) {
            'local' => 'ETB',
            'diaspora' => 'USD',
            default => null,
        };
        if ($expectedCurrency !== null && ! hash_equals($expectedCurrency, strtoupper((string) ($data['currency'] ?? '')))) {
            throw ValidationException::withMessages(['currency' => 'The checkout currency does not match the buyer mode.']);
        }

        $checkoutHash = hash('sha256', json_encode([$data, $userId], JSON_THROW_ON_ERROR));

        try {
            return DB::transaction(function () use ($data, $userId, $checkoutHash, $paymentGateway): Order {
                if (! blank($data['checkout_key'] ?? null)) {
                    $existing = Order::where('checkout_key', $data['checkout_key'])->lockForUpdate()->first();
                    if ($existing) {
                        return $this->reuseExisting($existing, $checkoutHash);
                    }
                }

                $quote = $this->quote($data, true);
                $order = Order::create([
                    'order_number' => $this->uniqueOrderNumber(),
                    'checkout_key' => $data['checkout_key'] ?? null,
                    'checkout_hash' => $checkoutHash,
                    'user_id' => $userId,
                    'buyer_mode' => $data['buyer_mode'],
                    'buyer_name' => $data['buyer']['name'],
                    'buyer_email' => strtolower($data['buyer']['email']),
                    'buyer_phone' => $data['buyer']['phone'],
                    'buyer_country' => $data['buyer']['country'],
                    'buyer_city' => $data['buyer']['city'] ?? null,
                    'recipient_name' => $data['recipient']['name'],
                    'recipient_email' => $data['recipient']['email'] ?? null,
                    'recipient_phone' => $data['recipient']['phone'],
                    'recipient_alternate_phone' => $data['recipient']['alternate_phone'] ?? null,
                    'delivery_city' => $data['delivery']['city'],
                    'sub_city' => $data['delivery']['sub_city'] ?? '',
                    'nearby_landmark' => $data['delivery']['landmark'] ?? null,
                    'delivery_address' => $data['delivery']['address'],
                    'delivery_date' => $data['delivery']['date'],
                    'delivery_time_window' => $data['delivery']['time_window'],
                    'occasion' => $data['occasion'] ?? null,
                    'is_anonymous' => $data['is_anonymous'] ?? false,
                    'greeting_card_message' => $data['gift_message'] ?? null,
                    'special_instructions' => $data['delivery']['instructions'] ?? null,
                    'surprise_package_id' => $quote['package']?->id,
                    'artist_id' => $quote['artist']?->id,
                    'artist_booking_status' => $quote['artist'] ? ArtistBookingStatus::Pending : ArtistBookingStatus::NotRequired,
                    'artist_service' => $quote['artist'] ? ($data['artist_service'] ?? null) : null,
                    'currency' => $quote['currency'],
                    'subtotal' => $quote['subtotal'],
                    'package_fee' => $quote['package_fee'],
                    'artist_fee' => $quote['artist_fee'],
                    'addons_fee' => $quote['addons_fee'],
                    'delivery_fee' => $quote['delivery_fee'],
                    'total_amount' => $quote['total'],
                    'cost_gift_procurement' => $quote['procurement_cost'],
                    'payment_gateway' => $paymentGateway,
                    'payment_status' => PaymentStatus::Pending,
                    'chapa_tx_ref' => ($paymentGateway === 'demo' ? 'demo-' : 'kima-').Str::lower(Str::random(24)),
                    'status' => OrderStatus::OrderReceived,
                ]);

                foreach ($quote['items'] as $item) {
                    $order->items()->create([
                        'product_id' => $item['product']->id,
                        'product_name' => $item['product']->name,
                        'selected_options' => $item['options'],
                        'quantity' => $item['quantity'],
                        'unit_price' => $item['unit_price'],
                        'total_price' => $item['total'],
                    ]);
                }

                foreach ($quote['addons'] as $addon) {
                    $order->addons()->create([
                        'package_addon_id' => $addon->id,
                        'name' => $addon->name,
                        'unit_price' => $this->money($addon, $quote['currency']),
                    ]);
                }

                $order->histories()->create([
                    'status' => OrderStatus::OrderReceived,
                    'public_note' => 'We have received your order. Please complete secure payment to confirm it.',
                    'internal_note' => 'Order created through the storefront.',
                    'changed_by' => $userId,
                ]);

                if (($data['recipient']['save'] ?? false) && $userId) {
                    $user = User::find($userId);
                    $user?->savedRecipients()->updateOrCreate(
                        ['phone' => $data['recipient']['phone']],
                        [
                            'name' => $data['recipient']['name'],
                            'delivery_city' => $data['delivery']['city'],
                            'sub_city' => $data['delivery']['sub_city'] ?? '',
                            'nearby_landmark' => $data['delivery']['landmark'] ?? null,
                            'delivery_address' => $data['delivery']['address'],
                        ],
                    );
                }

                return $order->fresh(['package', 'artist', 'items', 'addons', 'histories']);
            });
        } catch (QueryException $exception) {
            if (! in_array((string) $exception->getCode(), ['23000', '23505'], true)
                || blank($data['checkout_key'] ?? null)) {
                throw $exception;
            }

            $existing = Order::where('checkout_key', $data['checkout_key'])->first();
            if (! $existing) {
                throw $exception;
            }

            return $this->reuseExisting($existing, $checkoutHash);
        }
    }

    private function reuseExisting(Order $existing, string $checkoutHash): Order
    {
        if (! hash_equals((string) $existing->checkout_hash, $checkoutHash)) {
            throw ValidationException::withMessages(['checkout_key' => 'This checkout session has changed. Please review your order again.']);
        }

        return $existing->fresh(['package', 'artist', 'items', 'addons', 'histories']);
    }

    /** @return array<string, mixed> */
    public function quote(array $data, bool $lock = false): array
    {
        $currency = strtoupper($data['currency'] ?? 'ETB');
        abort_unless(in_array($currency, ['ETB', 'USD'], true), 422, 'Unsupported currency.');
        $itemsData = $data['items'] ?? [];
        $packageSlug = $data['package_slug'] ?? null;
        $occasionSlug = $data['occasion_slug'] ?? null;
        $occasion = $occasionSlug ? Occasion::active()->with(['packages', 'artists', 'addons'])->where('slug', $occasionSlug)->first() : null;
        if ($occasionSlug && ! $occasion) {
            throw ValidationException::withMessages(['occasion_slug' => 'This occasion collection is no longer available. Review your selection.']);
        }

        if (blank($itemsData) && blank($packageSlug)) {
            throw ValidationException::withMessages(['items' => 'Add a gift or choose a surprise package.']);
        }

        $products = Product::query()->active()->with(['attributes.options'])
            ->whereIn('id', collect($itemsData)->pluck('product_id')->filter())
            ->when($lock, fn ($query) => $query->lockForUpdate())->get()->keyBy('id');
        $subtotal = 0.0;
        $procurementCost = 0.0;
        $items = [];
        $requestedQuantities = [];
        foreach ($itemsData as $itemData) {
            $productId = (int) $itemData['product_id'];
            $requestedQuantities[$productId] = ($requestedQuantities[$productId] ?? 0) + (int) $itemData['quantity'];
        }

        foreach ($itemsData as $index => $itemData) {
            $product = $products->get((int) $itemData['product_id']);
            if (! $product) {
                throw ValidationException::withMessages(["items.{$index}.product_id" => 'This gift is no longer available.']);
            }
            $quantity = (int) $itemData['quantity'];
            $requestedQuantity = $requestedQuantities[$product->id] ?? $quantity;
            if ($quantity < 1 || $requestedQuantity > $product->stock_quantity) {
                throw ValidationException::withMessages(["items.{$index}.quantity" => "Only {$product->stock_quantity} units are available across all configurations of {$product->name}."]);
            }

            $selected = $itemData['options'] ?? [];
            $optionsTotal = 0.0;
            $normalizedOptions = [];
            foreach ($product->attributes as $attribute) {
                $optionId = isset($selected[$attribute->id]) ? (int) $selected[$attribute->id] : null;
                if ($attribute->is_required && ! $optionId) {
                    throw ValidationException::withMessages(["items.{$index}.options" => "Choose {$attribute->name} for {$product->name}."]);
                }
                if (! $optionId) {
                    continue;
                }
                $option = $attribute->options->firstWhere('id', $optionId);
                if (! $option) {
                    throw ValidationException::withMessages(["items.{$index}.options" => "Invalid {$attribute->name} option for {$product->name}."]);
                }
                $normalizedOptions[$attribute->id] = $option->id;
                $optionsTotal += $this->money($option, $currency, 'extra_price_');
            }

            $unitPrice = round($product->priceFor($currency) + $optionsTotal, 2);
            $total = round($unitPrice * $quantity, 2);
            $subtotal += $total;
            $procurementCost += $this->money($product, $currency, 'procurement_cost_') * $quantity;
            $items[] = compact('product', 'quantity', 'unitPrice', 'total') + ['unit_price' => $unitPrice, 'options' => $normalizedOptions];
        }

        $package = $packageSlug ? SurprisePackage::active()->where('slug', $packageSlug)
            ->when($lock, fn ($query) => $query->lockForUpdate())->first() : null;
        if ($packageSlug && ! $package) {
            throw ValidationException::withMessages(['package_slug' => 'This surprise package is no longer available.']);
        }
        if ($occasion && $package && ! $occasion->packages->contains('id', $package->id)) {
            throw ValidationException::withMessages(['package_slug' => 'This package is not part of the selected occasion collection.']);
        }
        $artist = null;
        if ($data['artist_id'] ?? null) {
            $artist = Artist::query()->when($lock, fn ($query) => $query->lockForUpdate())->find($data['artist_id']);
            if ($occasion && $artist && ! $occasion->artists->contains('id', $artist->id)) {
                throw ValidationException::withMessages(['artist_id' => 'This artist is not part of the selected occasion collection.']);
            }
            if (! $package?->requires_artist || ! $artist?->isAvailableOn($data['delivery']['date'])) {
                throw ValidationException::withMessages(['artist_id' => 'This artist is not available for the selected package and date.']);
            }
            if (blank($data['artist_service'] ?? null)
                || ! in_array($data['artist_service'], $artist->available_services ?? [], true)) {
                throw ValidationException::withMessages(['artist_service' => 'Choose a service offered by this artist.']);
            }
        }
        if ($package?->requires_artist && ! $artist) {
            throw ValidationException::withMessages(['artist_id' => 'Choose an artist for this surprise package.']);
        }

        $addons = PackageAddon::active()->whereIn('id', $data['addon_ids'] ?? [])
            ->when($lock, fn ($query) => $query->lockForUpdate())->get();
        if ($addons->count() !== count(array_unique($data['addon_ids'] ?? []))) {
            throw ValidationException::withMessages(['addon_ids' => 'One or more add-ons are no longer available.']);
        }
        foreach ($addons as $addon) {
            if ($occasion && ! $occasion->addons->contains('id', $addon->id)) {
                throw ValidationException::withMessages(['addon_ids' => "{$addon->name} is not part of the selected occasion collection."]);
            }
            if (! $package || ! $addon->appliesTo((string) $package->tier_level)) {
                throw ValidationException::withMessages(['addon_ids' => "{$addon->name} does not apply to this package."]);
            }
        }

        $packageFee = $package ? $this->money($package, $currency) : 0.0;
        $artistFee = $artist ? $this->money($artist, $currency, 'participation_fee_') : 0.0;
        $addonsFee = $addons->sum(fn (PackageAddon $addon): float => $this->money($addon, $currency));
        $deliveryFee = (float) config("kima.delivery_fee.{$currency}");
        $subtotal = round($subtotal, 2);

        return [
            'currency' => $currency,
            'items' => $items,
            'package' => $package,
            'artist' => $artist,
            'addons' => $addons,
            'subtotal' => $subtotal,
            'package_fee' => $packageFee,
            'artist_fee' => $artistFee,
            'addons_fee' => round($addonsFee, 2),
            'delivery_fee' => $deliveryFee,
            'total' => round($subtotal + $packageFee + $artistFee + $addonsFee + $deliveryFee, 2),
            'procurement_cost' => round($procurementCost, 2),
        ];
    }

    private function money($model, string $currency, string $prefix = 'price_'): float
    {
        $suffix = $currency === 'USD' ? 'usd' : 'etb';

        return (float) $model->{$prefix.$suffix};
    }

    private function uniqueOrderNumber(): string
    {
        do {
            $number = 'KG-'.now()->format('Y').'-'.Str::upper(Str::random(6));
        } while (Order::where('order_number', $number)->exists());

        return $number;
    }
}
