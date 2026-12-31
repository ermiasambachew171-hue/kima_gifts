<?php

namespace App\Services;

use App\Enums\ArtistBookingStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Artist;
use App\Models\ArtistServiceOffer;
use App\Models\Occasion;
use App\Models\Order;
use App\Models\Product;
use App\Models\SurprisePackage;
use App\Models\SurprisePackageItem;
use App\Models\User;
use DateTimeImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrderPricing
{
    /** Legacy keys are rejected by presence, including null and empty arrays. */
    public const LEGACY_PAYLOAD_FIELDS = [
        'occasion', 'occasion_id', 'mode', 'package_id', 'service_package_id',
        'service_tier', 'service_tier_slug', 'tier', 'tier_level', 'requires_artist',
        'addon_id', 'addon_ids', 'addons', 'addons_fee', 'package_addon_ids', 'package_addons',
    ];

    public function place(array $data, int $userId, string $paymentGateway = 'chapa'): Order
    {
        $customer = User::query()->whereKey($userId)->where('is_active', true)->first();
        if (! $customer) {
            throw ValidationException::withMessages(['checkout' => 'Sign in to an active Kima account before placing an order.']);
        }
        $buyerEmail = strtolower(trim((string) ($data['buyer']['email'] ?? '')));
        if ($buyerEmail === '' || ! hash_equals(strtolower((string) $customer->email), $buyerEmail)) {
            throw ValidationException::withMessages(['buyer.email' => 'The buyer email must match your signed-in Kima account.']);
        }
        // The service is also called directly by tests and other server-side
        // flows, so account identity cannot be enforced only by the controller.
        $data['buyer']['name'] = $customer->name;
        $data['buyer']['email'] = strtolower((string) $customer->email);
        if (! in_array($paymentGateway, ['chapa', 'demo'], true)) {
            throw ValidationException::withMessages(['checkout' => 'Unsupported payment flow.']);
        }
        if ($paymentGateway === 'demo') {
            $data['payment_gateway'] = 'demo';
        }

        $expectedCurrency = match ($data['buyer_mode'] ?? null) {
            'local' => 'ETB',
            'diaspora' => 'USD',
            default => null,
        };
        if ($expectedCurrency === null) {
            throw ValidationException::withMessages(['buyer_mode' => 'Choose a valid buyer mode.']);
        }
        if (! hash_equals($expectedCurrency, strtoupper((string) ($data['currency'] ?? '')))) {
            throw ValidationException::withMessages(['currency' => 'The checkout currency does not match the buyer mode.']);
        }

        $checkoutHash = hash('sha256', json_encode([$data, $userId], JSON_THROW_ON_ERROR));

        try {
            return DB::transaction(function () use ($data, $userId, $checkoutHash, $paymentGateway): Order {
                if (! blank($data['checkout_key'] ?? null)) {
                    $existing = Order::where('checkout_key', $data['checkout_key'])->lockForUpdate()->first();
                    if ($existing) {
                        return $this->reuseExisting($existing, $checkoutHash, $userId);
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
                    'occasion_id' => $quote['occasion']->id,
                    'is_anonymous' => $data['is_anonymous'] ?? false,
                    'greeting_card_message' => $data['gift_message'] ?? null,
                    'special_instructions' => $data['delivery']['instructions'] ?? null,
                    'surprise_package_id' => $quote['package']->id,
                    'service_package_id' => $quote['service_package']->id,
                    'artist_id' => $quote['artist']?->id,
                    'artist_booking_status' => $quote['artist'] ? ArtistBookingStatus::Pending : ArtistBookingStatus::NotRequired,
                    'artist_service' => $quote['artist_service']?->name,
                    'artist_service_reference' => $quote['artist_service']?->slug,
                    'artist_service_id' => $quote['artist_service']?->id,
                    'currency' => $quote['currency'],
                    'subtotal' => $quote['subtotal'],
                    'package_fee' => $quote['package_fee'],
                    'service_fee' => $quote['service_fee'],
                    'artist_fee' => $quote['artist_fee'],
                    'delivery_fee' => $quote['delivery_fee'],
                    'bundle_delivery_fee' => $quote['bundle_delivery_fee'],
                    'service_delivery_fee' => $quote['service_delivery_fee'],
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

                $order->histories()->create([
                    'status' => OrderStatus::OrderReceived,
                    'public_note' => 'We have received your order. Please complete secure payment to confirm it.',
                    'internal_note' => 'Occasion bundle order created through the storefront.',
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

                // Keep wasRecentlyCreated true so the controller sends the
                // order-request email once; idempotent replays use fresh().
                return $order->load(['occasion', 'package', 'servicePackage', 'artist', 'items', 'histories']);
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

            return $this->reuseExisting($existing, $checkoutHash, $userId);
        }
    }

    private function reuseExisting(Order $existing, string $checkoutHash, int $userId): Order
    {
        if ((int) $existing->user_id !== $userId || ! hash_equals((string) $existing->checkout_hash, $checkoutHash)) {
            throw ValidationException::withMessages(['checkout_key' => 'This checkout session has changed. Please review your order again.']);
        }

        return $existing->fresh(['occasion', 'package', 'servicePackage', 'artist', 'items', 'histories']);
    }

    /** @return array<string, mixed> */
    public function quote(array $data, bool $lock = false, bool $checkArtistAvailability = true): array
    {
        $currency = strtoupper((string) ($data['currency'] ?? 'ETB'));
        if (! in_array($currency, ['ETB', 'USD'], true)) {
            throw ValidationException::withMessages(['currency' => 'Unsupported currency.']);
        }
        $this->validateOccasionMode($data);
        foreach (['items', 'delivery'] as $arrayField) {
            if (array_key_exists($arrayField, $data) && $data[$arrayField] !== null && ! is_array($data[$arrayField])) {
                throw ValidationException::withMessages([$arrayField => "The {$arrayField} payload must be an object or array."]);
            }
        }

        $occasion = Occasion::active()->with([
            'packages' => fn ($query) => $query->active(),
            'products' => fn ($query) => $query->active(),
            'artists',
        ])->where('slug', $data['occasion_slug'])->first();
        if (! $occasion) {
            throw ValidationException::withMessages(['occasion_slug' => 'This occasion is no longer available. Review your selection.']);
        }

        $package = SurprisePackage::active()->giftBundles()
            ->with(['items.product.attributes.options'])
            ->where('slug', $data['package_slug'])
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->first();
        if (! $package) {
            throw ValidationException::withMessages(['package_slug' => 'Choose an active preconfigured gift bundle for this occasion.']);
        }
        if (! $occasion->packages->contains('id', $package->id)) {
            throw ValidationException::withMessages(['package_slug' => 'This gift bundle is not assigned to the selected occasion.']);
        }
        if ($package->items->isEmpty()) {
            throw ValidationException::withMessages(['package_slug' => 'This gift bundle has no preset gifts. Ask an administrator to configure it before checkout.']);
        }

        $servicePackage = SurprisePackage::active()->serviceTiers()
            ->with('items')->where('slug', $data['service_package_slug'])
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->first();
        if (! $servicePackage || ! in_array($servicePackage->tier_level, ['standard', 'vip', 'vvip'], true)) {
            throw ValidationException::withMessages(['service_package_slug' => 'Choose an active Standard, VIP, or VVIP service tier.']);
        }
        if ($servicePackage->items->isNotEmpty()) {
            throw ValidationException::withMessages(['service_package_slug' => 'A service tier cannot contain preset gifts. Ask an administrator to review it.']);
        }

        $extras = array_values($data['items'] ?? []);
        $includedProductIds = $package->items->pluck('product_id')->map(fn ($id): int => (int) $id)->all();
        if (count($includedProductIds) !== count(array_unique($includedProductIds))) {
            throw ValidationException::withMessages(['package_slug' => 'A gift bundle cannot contain duplicate product presets. Ask an administrator to review it.']);
        }
        foreach ($extras as $index => $item) {
            if (! is_array($item)) {
                throw ValidationException::withMessages(["items.{$index}" => 'Each gift line must be an object with a product, quantity, and option map.']);
            }
            if (in_array((int) ($item['product_id'] ?? 0), $includedProductIds, true)) {
                throw ValidationException::withMessages(["items.{$index}.product_id" => 'This gift is locked in the selected bundle and cannot also be added as an extra.']);
            }
            if (! $occasion->products->contains('id', (int) ($item['product_id'] ?? 0))) {
                throw ValidationException::withMessages(["items.{$index}.product_id" => 'This gift is not eligible as an extra for the selected occasion.']);
            }
        }

        $itemsData = [];
        foreach ($package->items as $packageItem) {
            $product = $packageItem->product;
            if (! $product || ! $product->is_active || $product->trashed()) {
                throw ValidationException::withMessages(['package_slug' => 'A gift in this bundle is no longer available. Ask an administrator to review it.']);
            }
            $quantity = (int) $packageItem->quantity;
            if ($quantity < 1 || $quantity > 50) {
                throw ValidationException::withMessages(['package_slug' => "The configured quantity for {$product->name} is invalid."]);
            }
            $itemsData[] = [
                'product_id' => $product->id,
                'quantity' => $quantity,
                'options' => $this->packageItemOptions($packageItem),
                'locked' => true,
                'package_item_id' => $packageItem->id,
            ];
        }
        foreach ($extras as $item) {
            $itemsData[] = [
                'product_id' => (int) ($item['product_id'] ?? 0),
                'quantity' => (int) ($item['quantity'] ?? 0),
                'options' => $item['options'] ?? [],
                'locked' => false,
                'package_item_id' => null,
            ];
        }
        if (count($itemsData) > 50) {
            throw ValidationException::withMessages(['items' => 'The bundle and additional gifts exceed the 50-line checkout limit.']);
        }

        $products = Product::query()->active()->with(['attributes.options'])
            ->whereIn('id', collect($itemsData)->pluck('product_id')->filter())
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->get()->keyBy('id');
        $requestedQuantities = [];
        foreach ($itemsData as $itemData) {
            $productId = (int) $itemData['product_id'];
            $requestedQuantities[$productId] = ($requestedQuantities[$productId] ?? 0) + (int) $itemData['quantity'];
        }

        $subtotal = 0.0;
        $procurementCost = 0.0;
        $items = [];
        foreach ($itemsData as $index => $itemData) {
            $product = $products->get((int) $itemData['product_id']);
            if (! $product) {
                throw ValidationException::withMessages(["items.{$index}.product_id" => 'This gift is no longer available.']);
            }
            $quantity = (int) $itemData['quantity'];
            $requestedQuantity = $requestedQuantities[$product->id] ?? $quantity;
            if ($quantity < 1 || $quantity > 50 || $requestedQuantity > $product->stock_quantity) {
                throw ValidationException::withMessages(["items.{$index}.quantity" => "Only {$product->stock_quantity} units are available across the bundle and all extra configurations of {$product->name}."]);
            }

            [$normalizedOptions, $optionsTotal] = $this->validateItemOptions(
                $product,
                $itemData['options'],
                $currency,
                $index,
                (bool) $itemData['locked'],
            );
            $unitPrice = round($product->priceFor($currency) + $optionsTotal, 2);
            $total = round($unitPrice * $quantity, 2);
            $subtotal += $total;
            $procurementCost += $this->money($product, $currency, 'procurement_cost_') * $quantity;
            $items[] = [
                'product' => $product,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'total' => $total,
                'options' => $normalizedOptions,
                'locked' => (bool) $itemData['locked'],
                'package_item_id' => $itemData['package_item_id'],
            ];
        }

        $artistSelection = $this->resolveArtist($data, $occasion, $package, $servicePackage, $lock, $checkArtistAvailability);
        $artist = $artistSelection['artist'] ?? null;
        $packageFee = $this->money($package, $currency);
        $serviceFee = $this->money($servicePackage, $currency);
        $artistFee = $artistSelection ? $artistSelection['offer']->priceFor($currency) : 0.0;
        $bundleDeliveryFee = $this->money($package, $currency, 'delivery_fee_');
        $serviceDeliveryFee = $this->money($servicePackage, $currency, 'delivery_fee_');
        $deliveryFee = round($bundleDeliveryFee + $serviceDeliveryFee, 2);
        $subtotal = round($subtotal, 2);

        return [
            'currency' => $currency,
            'occasion' => $occasion,
            'items' => $items,
            'package' => $package,
            'service_package' => $servicePackage,
            'artist' => $artist,
            'artist_service' => $artistSelection['service'] ?? null,
            'artist_service_id' => ($artistSelection['service'] ?? null)?->id,
            'artist_service_reference' => ($artistSelection['service'] ?? null)?->slug,
            'artist_service_offer' => $artistSelection['offer'] ?? null,
            'subtotal' => $subtotal,
            'package_fee' => $packageFee,
            'service_fee' => $serviceFee,
            'artist_fee' => $artistFee,
            'delivery_fee' => $deliveryFee,
            'bundle_delivery_fee' => $bundleDeliveryFee,
            'service_delivery_fee' => $serviceDeliveryFee,
            'total' => round($subtotal + $packageFee + $serviceFee + $artistFee + $deliveryFee, 2),
            'procurement_cost' => round($procurementCost, 2),
        ];
    }

    /**
     * Validate the complete selection once, then resolve all future dates that
     * are blocked for that same bundle, tier, and offered artist service.
     * Gift items/options are validated by the quote but are not rule identity.
     *
     * @return array{artist_available: bool, configuration: array<string, int>, unavailable_dates: list<string>}
     */
    public function availabilityCalendar(array $data): array
    {
        // The reference date only satisfies quote validation. Availability is
        // evaluated below for every future blocked date, not just this date.
        $quote = $this->quote($data, false, false);
        $artist = $quote['artist'];
        if (! $artist) {
            throw ValidationException::withMessages(['artist_id' => 'Choose an artist for the selected VIP or VVIP service tier.']);
        }
        $configuration = [
            'surprise_package_id' => (int) $quote['package']->id,
            'service_package_id' => (int) $quote['service_package']->id,
            'artist_service_id' => (int) $quote['artist_service']->id,
        ];
        $from = $data['from'] ?? $data['delivery']['date'];

        return [
            'artist_available' => (bool) $artist->is_available,
            'configuration' => $configuration,
            'unavailable_dates' => $artist->unavailableDatesForConfiguration($configuration, $from),
        ];
    }

    /** @param array<string, mixed> $data */
    private function validateOccasionMode(array $data): void
    {
        foreach (self::LEGACY_PAYLOAD_FIELDS as $legacyField) {
            if (array_key_exists($legacyField, $data)) {
                throw ValidationException::withMessages([$legacyField => 'Legacy package, tier, occasion, and paid add-on fields are not accepted. Use occasion_slug, package_slug, and service_package_slug with gift extras only.']);
            }
        }
        if (($data['checkout_mode'] ?? null) !== 'occasion_bundle') {
            throw ValidationException::withMessages(['checkout_mode' => 'Checkout requires the occasion_bundle mode. Legacy package, tier, and gift-only checkouts are not accepted.']);
        }
        foreach (['occasion_slug', 'package_slug', 'service_package_slug'] as $field) {
            if (! is_string($data[$field] ?? null) || trim($data[$field]) === '') {
                throw ValidationException::withMessages([$field => 'This field is required for occasion bundle checkout.']);
            }
        }
    }

    /** @return array{0: array<int, int>, 1: float} */
    private function validateItemOptions(Product $product, mixed $selected, string $currency, int $index, bool $locked): array
    {
        if (! is_array($selected)) {
            throw ValidationException::withMessages(["items.{$index}.options" => "Options for {$product->name} must be an attribute-option map."]);
        }
        $normalizedSelection = [];
        foreach ($selected as $attributeId => $optionId) {
            if (! $this->validOptionId($attributeId) || ! $this->validOptionId($optionId)) {
                throw ValidationException::withMessages(["items.{$index}.options" => "Options for {$product->name} contain an invalid attribute or option ID."]);
            }
            $normalizedAttributeId = (int) $attributeId;
            if (array_key_exists($normalizedAttributeId, $normalizedSelection)) {
                throw ValidationException::withMessages(["items.{$index}.options" => "Options for {$product->name} contain a duplicate attribute."]);
            }
            $normalizedSelection[$normalizedAttributeId] = (int) $optionId;
        }
        $selected = $normalizedSelection;
        $attributeIds = $product->attributes->modelKeys();
        if (array_diff(array_keys($selected), $attributeIds) !== []) {
            throw ValidationException::withMessages(["items.{$index}.options" => "One or more options do not belong to {$product->name}."]);
        }

        $optionsTotal = 0.0;
        $normalized = [];
        foreach ($product->attributes as $attribute) {
            $optionId = $selected[$attribute->id] ?? null;
            if ($attribute->is_required && ! $optionId && ! $locked) {
                throw ValidationException::withMessages(["items.{$index}.options" => "Choose {$attribute->name} for {$product->name}."]);
            }
            if (! $optionId) {
                continue;
            }
            $option = $attribute->options->firstWhere('id', $optionId);
            if (! $option) {
                throw ValidationException::withMessages(["items.{$index}.options" => "Invalid {$attribute->name} option for {$product->name}."]);
            }
            $normalized[$attribute->id] = $option->id;
            $optionsTotal += $this->money($option, $currency, 'extra_price_');
        }

        return [$this->optionMap($normalized), $optionsTotal];
    }

    /** @return array{artist: Artist, service: \App\Models\ArtistService, offer: ArtistServiceOffer}|null */
    private function resolveArtist(
        array $data,
        Occasion $occasion,
        SurprisePackage $package,
        SurprisePackage $tier,
        bool $lock,
        bool $checkAvailability,
    ): ?array
    {
        $requiresArtist = $tier->requiresArtist();
        $artistId = $data['artist_id'] ?? null;
        $requestedId = $data['artist_service_id'] ?? null;
        if (! $requiresArtist) {
            if ($artistId !== null || $requestedId !== null || ($data['artist_service'] ?? null) !== null) {
                throw ValidationException::withMessages(['artist_id' => 'Standard is delivery-person-only. Remove the artist and artist service from this order.']);
            }

            return null;
        }

        if (blank($artistId)) {
            throw ValidationException::withMessages(['artist_id' => 'VIP and VVIP require an artist assigned to the selected occasion.']);
        }
        $artist = Artist::query()->when($lock, fn ($query) => $query->lockForUpdate())->find($artistId);
        if (! $artist || ! $occasion->artists->contains('id', $artist->id)) {
            throw ValidationException::withMessages(['artist_id' => 'Choose an artist assigned to the selected occasion.']);
        }

        $date = $data['delivery']['date'] ?? null;
        $parsed = is_string($date) ? DateTimeImmutable::createFromFormat('!Y-m-d', $date) : false;
        if (! $parsed || $parsed->format('Y-m-d') !== $date
            || Carbon::instance($parsed)->lessThanOrEqualTo(now()->startOfDay())) {
            throw ValidationException::withMessages(['delivery.date' => 'Choose a valid future delivery date for the artist.']);
        }
        if ($checkAvailability && ! $artist->isAvailableOn($date)) {
            throw ValidationException::withMessages(['artist_id' => 'This artist is unavailable on the selected date.']);
        }

        if ($requestedId === '') {
            $requestedId = null;
        }
        if ($requestedId !== null && (! is_numeric($requestedId) || (float) $requestedId !== (float) (int) $requestedId || (int) $requestedId < 1)) {
            throw ValidationException::withMessages(['artist_service_id' => 'Choose a valid service offered by this artist.']);
        }
        $requestedId = $requestedId === null ? null : (int) $requestedId;
        $requested = $data['artist_service'] ?? null;
        if ($requested !== null && ! is_string($requested)) {
            throw ValidationException::withMessages(['artist_service' => 'Choose a service offered by this artist.']);
        }
        $requested = trim((string) $requested);
        $offers = ArtistServiceOffer::query()->with('service')
            ->where('artist_id', $artist->id)
            ->where('is_active', true)
            ->whereHas('service', fn ($query) => $query->active())
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->get()
            ->sortBy([['sort_order', 'asc'], ['id', 'asc']])
            ->values();

        if ($requestedId === null && $requested === '') {
            $default = $tier->defaultArtistService;
            if (! $default || ! $default->is_active) {
                throw ValidationException::withMessages(['artist_service' => 'This tier has no active default artist service. Choose an offered service or ask an administrator to configure the default.']);
            }
            $offer = $offers->firstWhere('artist_service_id', $default->id);
            if (! $offer) {
                throw ValidationException::withMessages(['artist_service' => 'This artist does not offer the tier default. Choose one of this artist’s available services.']);
            }
        } else {
            // When both fields are present they must identify the same offer;
            // a valid name cannot be paired with another service's stable ID.
            $offer = $offers->first(function (ArtistServiceOffer $offer) use ($requestedId, $requested): bool {
                if ($requestedId !== null && (int) $offer->artist_service_id !== $requestedId) {
                    return false;
                }
                if ($requested !== '') {
                    $reference = Str::lower($requested);
                    if (! in_array($reference, [Str::lower((string) $offer->service->name), Str::lower((string) $offer->service->slug)], true)) {
                        return false;
                    }
                }

                return true;
            });
        }

        if (! $offer || ! $offer->service) {
            throw ValidationException::withMessages(['artist_service' => 'Choose an active service offered by this artist; the ID and name must match when both are supplied.']);
        }

        if ($checkAvailability && $artist->hasConfigurationUnavailabilityOn($date, [
            'surprise_package_id' => (int) $package->id,
            'service_package_id' => (int) $tier->id,
            'artist_service_id' => (int) $offer->service->id,
        ])) {
            throw ValidationException::withMessages([
                'delivery.date' => 'This artist is unavailable for the selected gift bundle, service tier, and artist service on this date. Choose another date or configuration.',
            ]);
        }

        return ['artist' => $artist, 'service' => $offer->service, 'offer' => $offer];
    }

    /** @return array<int, int> */
    private function packageItemOptions(SurprisePackageItem $packageItem): array
    {
        $product = $packageItem->product;
        $configured = $packageItem->selected_options ?? [];
        $normalized = [];
        if (! is_array($configured)) {
            throw ValidationException::withMessages(['package_slug' => "The preset options for {$product->name} are invalid. Ask an administrator to review them."]);
        }

        foreach ($configured as $attributeId => $optionId) {
            $attribute = $this->validOptionId($attributeId) && $this->validOptionId($optionId)
                ? $product->attributes->firstWhere('id', (int) $attributeId)
                : null;
            $option = $attribute?->options->firstWhere('id', (int) $optionId);
            if (! $attribute || ! $option) {
                throw ValidationException::withMessages(['package_slug' => "The preset options for {$product->name} are invalid. Ask an administrator to review them."]);
            }
            if (array_key_exists($attribute->id, $normalized)) {
                throw ValidationException::withMessages(['package_slug' => "The preset options for {$product->name} contain a duplicate attribute. Ask an administrator to review them."]);
            }
            $normalized[$attribute->id] = $option->id;
        }

        foreach ($product->attributes as $attribute) {
            if (isset($normalized[$attribute->id])) {
                continue;
            }
            $fallback = $attribute->is_required ? $attribute->options->first() : null;
            if ($attribute->is_required && ! $fallback) {
                throw ValidationException::withMessages(['package_slug' => "{$product->name} has a required option with no available choice."]);
            }
            if ($fallback) {
                $normalized[$attribute->id] = $fallback->id;
            }
        }

        return $this->optionMap($normalized);
    }

    private function validOptionId(mixed $value): bool
    {
        return is_numeric($value)
            && (float) $value === (float) (int) $value
            && (int) $value > 0;
    }

    /** @return array<int, int> */
    private function optionMap(mixed $options): array
    {
        if (! is_array($options)) {
            return [];
        }
        $normalized = [];
        foreach ($options as $attributeId => $optionId) {
            if (is_numeric($attributeId) && is_numeric($optionId)) {
                $normalized[(int) $attributeId] = (int) $optionId;
            }
        }
        ksort($normalized);

        return $normalized;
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
