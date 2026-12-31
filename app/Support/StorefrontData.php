<?php

namespace App\Support;

use App\Models\Artist;
use App\Models\Category;
use App\Models\Occasion;
use App\Models\Order;
use App\Models\Product;
use App\Models\SavedRecipient;
use App\Models\SurprisePackage;
use App\Models\TestimonialShowcase;
use Illuminate\Support\Carbon;

class StorefrontData
{
    /**
     * Complete active records for client-side saved-line and navigation lookups.
     * Page controllers still supply separate curated props for what a destination
     * displays; this catalog must never be used to bypass server quote validation.
     *
     * @return array<string, array<int, array<string, mixed>>>
     */
    public static function activeCatalog(): array
    {
        return [
            'categories' => Category::active()->orderBy('sort_order')->orderBy('name')->get()
                ->map(self::category(...))->values()->all(),
            'occasions' => Occasion::active()
                ->with([
                    'packages' => fn ($query) => $query->active(),
                    'products' => fn ($query) => $query->active(),
                    'artists',
                ])
                ->orderBy('sort_order')->orderBy('name')->get()
                ->map(self::occasionCatalog(...))->values()->all(),
            'products' => Product::query()->active()->with(['category', 'attributes.options'])
                ->orderByDesc('is_featured')->orderBy('name')->get()
                ->map(self::product(...))->values()->all(),
            'packages' => SurprisePackage::active()->with(['items.product.attributes.options', 'defaultArtistService'])
                ->orderBy('price_etb')->get()->map(self::package(...))->values()->all(),
            'artists' => Artist::query()->with(['unavailabilities', 'serviceOffers.service'])
                ->orderByDesc('is_featured')->orderBy('name')->get()
                ->map(self::artist(...))->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    public static function category(Category $category): array
    {
        return [
            'id' => $category->id,
            'name' => $category->name,
            'slug' => $category->slug,
            'description' => $category->description,
            'image' => Media::url($category->image_path),
            'translations' => self::am([
                'name' => $category->name_am,
                'description' => $category->description_am,
            ]),
        ];
    }

    /** @return array<string, mixed> */
    public static function occasion(Occasion $occasion): array
    {
        $packages = $occasion->relationLoaded('packages')
            ? $occasion->packages->where('is_active', true)->values()
            : collect();

        return [
            'id' => $occasion->id,
            'name' => $occasion->name,
            'slug' => $occasion->slug,
            'description' => $occasion->description,
            'image' => Media::url($occasion->image_path),
            'video' => Media::url($occasion->video_path) ?: $occasion->video_url,
            'featured' => (bool) $occasion->is_featured,
            'sortOrder' => (int) $occasion->sort_order,
            'packageCount' => $packages->count(),
            'startingPriceEtb' => $packages->isNotEmpty() ? (float) $packages->min('price_etb') : null,
            'startingPriceUsd' => $packages->isNotEmpty() ? (float) $packages->min('price_usd') : null,
            'translations' => self::am([
                'name' => $occasion->name_am,
                'description' => $occasion->description_am,
            ]),
        ];
    }

    /** @return array<string, mixed> */
    public static function occasionCatalog(Occasion $occasion): array
    {
        return self::occasion($occasion) + [
            'productIds' => $occasion->products->modelKeys(),
            'packageIds' => $occasion->packages->modelKeys(),
            'artistIds' => $occasion->artists->modelKeys(),
        ];
    }

    /** @return array<string, mixed> */
    public static function product(Product $product): array
    {
        $gallery = array_values(array_filter(array_map(
            fn (?string $path): ?string => Media::url($path),
            $product->gallery ?? [],
        )));
        $onSaleEtb = filled($product->discount_price_etb);
        $onSaleUsd = filled($product->discount_price_usd);

        return [
            'id' => $product->id,
            'slug' => $product->slug,
            'name' => $product->name,
            'sku' => $product->sku,
            'category' => $product->category?->name ?? 'Kima Gifts',
            'categorySlug' => $product->category?->slug ?? '',
            'shortDescription' => $product->short_description,
            'description' => $product->description,
            'priceEtb' => $product->priceFor('ETB'),
            'priceUsd' => $product->priceFor('USD'),
            'compareAtEtb' => $onSaleEtb ? (float) $product->price_etb : null,
            'compareAtUsd' => $onSaleUsd ? (float) $product->price_usd : null,
            'image' => $gallery[0] ?? Media::url($product->category?->image_path),
            'gallery' => $gallery,
            'rating' => (float) $product->average_rating,
            'reviews' => (int) $product->reviews_count,
            'stock' => (int) $product->stock_quantity,
            'featured' => (bool) $product->is_featured,
            'occasions' => $product->occasions ?? [],
            'attributes' => $product->attributes->map(fn ($attribute): array => [
                'id' => $attribute->id,
                'name' => $attribute->name,
                'required' => (bool) $attribute->is_required,
                'options' => $attribute->options->map(fn ($option): array => [
                    'id' => $option->id,
                    'label' => $option->label,
                    'extraPriceEtb' => (float) $option->extra_price_etb,
                    'extraPriceUsd' => (float) $option->extra_price_usd,
                ])->values()->all(),
            ])->values()->all(),
            'translations' => self::am([
                'name' => $product->name_am,
                'shortDescription' => $product->short_description_am,
                'description' => $product->description_am,
                'category' => $product->category?->name_am,
                'occasions' => $product->occasions_am ?? [],
                'attributes' => self::productAttributeTranslations($product),
            ]),
        ];
    }

    /** @return array<string, mixed> */
    public static function package(SurprisePackage $package): array
    {
        $package->loadMissing(['items.product.attributes.options', 'defaultArtistService']);
        $defaultService = $package->defaultArtistService;

        return [
            'id' => $package->id,
            'slug' => $package->slug,
            'name' => $package->name,
            'type' => $package->package_type,
            'tier' => $package->tier_level,
            'tagline' => $package->tagline,
            'description' => $package->description,
            'priceEtb' => (float) $package->price_etb,
            'priceUsd' => (float) $package->price_usd,
            'deliveryFeeEtb' => (float) $package->delivery_fee_etb,
            'deliveryFeeUsd' => (float) $package->delivery_fee_usd,
            'defaultArtistService' => $defaultService?->is_active ? [
                'id' => $defaultService->id,
                'name' => $defaultService->name,
                'reference' => $defaultService->slug,
            ] : null,
            'occasionServices' => $package->occasion_services ?? [],
            'includedItems' => $package->items->map(fn ($item): array => [
                'id' => $item->id,
                'productId' => $item->product_id,
                'quantity' => (int) $item->quantity,
                'options' => $item->selected_options ?? [],
            ])->values()->all(),
            'popular' => (bool) $package->is_popular,
            'translations' => self::am([
                'name' => $package->name_am,
                'tagline' => $package->tagline_am,
                'description' => $package->description_am,
                'occasionServices' => $package->occasion_services_am ?? [],
            ]),
        ];
    }

    /** @return array<string, mixed> */
    public static function artist(Artist $artist): array
    {
        $artist->loadMissing(['unavailabilities', 'serviceOffers.service']);
        $unavailableDates = $artist->unavailabilities
            ->filter(fn ($date): bool => $date->unavailable_date->toDateString() >= now()->toDateString())
            ->sortBy('unavailable_date')
            ->map(fn ($date): string => $date->unavailable_date->toDateString())
            ->values()->all();
        $offers = $artist->serviceOffers
            ->filter(fn ($offer): bool => $offer->is_active && $offer->service?->is_active)
            ->sortBy([['sort_order', 'asc'], ['id', 'asc']])
            ->values();
        $serviceTranslations = $offers->mapWithKeys(fn ($offer): array => [
            $offer->service->name => $offer->service->name_am,
        ])->filter(fn (?string $translation): bool => filled($translation))->all();

        return [
            'id' => $artist->id,
            'slug' => $artist->slug,
            'name' => $artist->name,
            'stageName' => $artist->stage_name,
            'role' => $artist->role_type,
            'bio' => $artist->bio,
            'avatar' => $artist->avatarUrl(),
            'previewVideoUrl' => $artist->preview_video_url,
            // Minimum active offer prices power the public "from" label only.
            // Checkout always uses the selected offer, never these minimums.
            'feeEtb' => (float) ($offers->min(fn ($offer): float => (float) $offer->price_etb) ?? 0),
            'feeUsd' => (float) ($offers->min(fn ($offer): float => (float) $offer->price_usd) ?? 0),
            'services' => $offers->map(fn ($offer): string => $offer->service->name)->values()->all(),
            'serviceOffers' => $offers->map(fn ($offer): array => [
                'id' => $offer->id,
                'serviceId' => $offer->artist_service_id,
                'name' => $offer->service->name,
                'reference' => $offer->service->slug,
                'priceEtb' => (float) $offer->price_etb,
                'priceUsd' => (float) $offer->price_usd,
            ])->values()->all(),
            'available' => (bool) $artist->is_available,
            'featured' => (bool) $artist->is_featured,
            'unavailableDates' => $unavailableDates,
            'translations' => self::am([
                'name' => $artist->name_am,
                'stageName' => $artist->stage_name_am,
                'bio' => $artist->bio_am,
                'services' => $serviceTranslations,
            ]),
        ];
    }

    /** @return array<string, mixed> */
    public static function moment(TestimonialShowcase $moment): array
    {
        return [
            'id' => $moment->id,
            'title' => $moment->title,
            'customerName' => $moment->customer_name,
            'customerLocation' => $moment->customer_location,
            'recipientCity' => $moment->recipient_city,
            'tier' => $moment->surprise_tier->value,
            'artistName' => $moment->artist?->name,
            'quote' => $moment->quote,
            'rating' => $moment->rating,
            'mediaType' => $moment->media_type,
            'media' => $moment->mediaUrl(),
            'videoUrl' => $moment->video_url,
            'featured' => (bool) $moment->is_featured,
            'translations' => self::am([
                'title' => $moment->title_am,
                'customerName' => $moment->customer_name_am,
                'customerLocation' => $moment->customer_location_am,
                'recipientCity' => $moment->recipient_city_am,
                'artistName' => $moment->artist?->name_am,
                'quote' => $moment->quote_am,
            ]),
        ];
    }

    /** @return array<string, mixed> */
    private static function am(array $values): array
    {
        return ['am' => self::present($values)];
    }

    /** @return array<string, mixed> */
    private static function present(array $values): array
    {
        return array_filter($values, fn ($value): bool => is_array($value) ? $value !== [] : filled($value));
    }

    /** @return array<int, array<string, mixed>> */
    private static function productAttributeTranslations(Product $product): array
    {
        return $product->attributes->mapWithKeys(function ($attribute): array {
            $options = $attribute->options->mapWithKeys(fn ($option): array => [
                $option->id => self::present(['label' => $option->label_am]),
            ])->filter(fn (array $values): bool => $values !== []);

            return [$attribute->id => self::present([
                'name' => $attribute->name_am,
                'options' => $options->all(),
            ])];
        })->filter(fn (array $values): bool => $values !== [])->all();
    }

    /** @return array<string, mixed> */
    public static function recipient(SavedRecipient $recipient): array
    {
        return [
            'id' => $recipient->id,
            'name' => $recipient->name,
            'phone' => $recipient->phone,
            'relation' => $recipient->relationship,
            'city' => $recipient->delivery_city,
            'subCity' => $recipient->sub_city,
            'landmark' => $recipient->nearby_landmark,
            'address' => $recipient->delivery_address,
        ];
    }

    /** @return array<string, mixed> */
    public static function trackingOrder(Order $order, bool $includePrivateDelivery = true): array
    {
        $order->loadMissing(['artistService']);
        [$bundleDeliveryFee, $serviceDeliveryFee] = self::deliverySnapshot($order);
        $data = [
            'orderNumber' => $order->order_number,
            'status' => $order->status->value,
            'statusLabel' => $order->status->label(),
            'paymentStatus' => $order->payment_status->value,
            'paymentMode' => in_array($order->payment_gateway, ['demo', 'manual'], true) ? $order->payment_gateway : 'chapa',
            'currency' => $order->currency,
            'subtotal' => (float) $order->subtotal,
            'packageFee' => (float) $order->package_fee,
            'serviceFee' => (float) $order->service_fee,
            'artistFee' => (float) $order->artist_fee,
            'deliveryFee' => (float) $order->delivery_fee,
            'bundleDeliveryFee' => $bundleDeliveryFee,
            'serviceDeliveryFee' => $serviceDeliveryFee,
            'total' => (float) $order->total_amount,
            'recipientName' => $order->recipient_name,
            'deliveryCity' => $order->delivery_city,
            'subCity' => $order->sub_city,
            'address' => $order->delivery_address,
            'landmark' => $order->nearby_landmark,
            'deliveryDate' => $order->delivery_date?->toDateString(),
            'deliveryTimeWindow' => $order->delivery_time_window,
            'giftMessage' => $order->greeting_card_message,
            'occasion' => $order->occasion?->name,
            'giftBundle' => $order->package?->name,
            'serviceTier' => $order->servicePackage?->name,
            'artistName' => $order->artist?->name,
            'artistAvatar' => $order->artist?->avatarUrl(),
            'artistBookingStatus' => $order->artist_booking_status->value,
            'artistService' => $order->artist_service,
            'artistServiceReference' => $order->artist_service_reference,
            'proofMedia' => array_values(array_filter(array_map(
                function (?string $path) use ($order): ?array {
                    $url = Media::proofUrl($order, $path);

                    return $url ? [
                        'url' => $url,
                        'type' => preg_match('/\.(mp4|mov)(?:$|\?)/i', $path ?? '') ? 'video' : 'image',
                    ] : null;
                },
                $order->proof_media_paths ?? [],
            ))),
            'history' => $order->histories->map(fn ($history): array => [
                'status' => $history->status->value,
                'label' => $history->status->label(),
                'note' => $history->public_note,
                'createdAt' => $history->created_at?->toIso8601String(),
            ])->values()->all(),
            'translations' => self::am([
                'occasion' => $order->occasion?->name_am,
                'giftBundle' => $order->package?->name_am,
                'serviceTier' => $order->servicePackage?->name_am,
                'artistName' => $order->artist?->name_am,
                'artistService' => $order->artist_service
                    ? ($order->artistService?->name_am ?? ($order->artist?->available_services_am[$order->artist_service] ?? null))
                    : null,
            ]),
        ];

        if (! $includePrivateDelivery) {
            unset($data['recipientName'], $data['address'], $data['landmark'], $data['giftMessage'], $data['artistAvatar']);
        }

        return $data;
    }

    /** @return array<string, mixed> */
    public static function demoPaymentOrder(Order $order): array
    {
        return self::paymentOrder($order);
    }

    /** Shared itemized payment summary for demo checkout and customer receipts. */
    public static function paymentOrder(Order $order): array
    {
        $order->load(['items.product.attributes.options', 'occasion', 'package', 'servicePackage', 'artist', 'artistService']);
        [$bundleDeliveryFee, $serviceDeliveryFee] = self::deliverySnapshot($order);

        return [
            'id' => $order->id,
            'orderNumber' => $order->order_number,
            'paymentStatus' => $order->payment_status->value,
            'statusLabel' => $order->status->label(),
            'currency' => $order->currency,
            'occasion' => $order->occasion ? [
                'name' => $order->occasion->name,
                'translations' => self::am(['name' => $order->occasion->name_am]),
            ] : null,
            'subtotal' => (float) $order->subtotal,
            'packageFee' => (float) $order->package_fee,
            'serviceFee' => (float) $order->service_fee,
            'artistFee' => (float) $order->artist_fee,
            'deliveryFee' => (float) $order->delivery_fee,
            'bundleDeliveryFee' => $bundleDeliveryFee,
            'serviceDeliveryFee' => $serviceDeliveryFee,
            'total' => (float) $order->total_amount,
            'items' => $order->items->map(function ($item): array {
                $options = collect($item->selected_options ?? [])->map(function ($optionId, $attributeId) use ($item): ?array {
                    $attribute = $item->product?->attributes->firstWhere('id', (int) $attributeId);
                    $option = $attribute?->options->firstWhere('id', (int) $optionId);
                    if (! $attribute || ! $option) return null;

                    $canonical = $attribute->name.': '.$option->label;
                    $translated = filled($attribute->name_am) || filled($option->label_am)
                        ? ($attribute->name_am ?: $attribute->name).': '.($option->label_am ?: $option->label)
                        : null;

                    return ['canonical' => $canonical, 'translation' => $translated];
                })->filter()->values();
                $optionTranslations = $options->mapWithKeys(fn (array $option): array => [
                    $option['canonical'] => $option['translation'],
                ])->filter(fn (?string $value): bool => filled($value))->all();
                $productNameTranslation = $item->product && $item->product->name === $item->product_name
                    ? $item->product->name_am
                    : null;

                return [
                    'name' => $item->product_name,
                    'quantity' => $item->quantity,
                    'total' => (float) $item->total_price,
                    'options' => $options->pluck('canonical')->all(),
                    'translations' => self::am([
                        'name' => $productNameTranslation,
                        'options' => $optionTranslations,
                    ]),
                ];
            })->values()->all(),
            'giftBundle' => $order->package ? [
                'name' => $order->package->name,
                'total' => (float) $order->package_fee,
                'translations' => self::am(['name' => $order->package->name_am]),
            ] : null,
            'serviceTier' => $order->servicePackage ? [
                'name' => $order->servicePackage->name,
                'total' => (float) $order->service_fee,
                'translations' => self::am(['name' => $order->servicePackage->name_am]),
            ] : null,
            'artist' => $order->artist ? [
                'name' => $order->artist->name,
                'service' => $order->artist_service,
                'serviceReference' => $order->artist_service_reference,
                'total' => (float) $order->artist_fee,
                'translations' => self::am([
                    'name' => $order->artist->name_am,
                    'service' => $order->artist_service
                        ? ($order->artistService?->name_am ?? ($order->artist->available_services_am[$order->artist_service] ?? null))
                        : null,
                ]),
            ] : null,
        ];
    }

    /** @return array{0: float, 1: float} */
    public static function deliverySnapshot(Order $order): array
    {
        $bundle = (float) $order->bundle_delivery_fee;
        $tier = (float) $order->service_delivery_fee;
        if ($bundle == 0.0 && $tier == 0.0 && (float) $order->delivery_fee != 0.0) {
            // Pre-split records have only the authoritative aggregate column.
            $bundle = (float) $order->delivery_fee;
        }

        return [$bundle, $tier];
    }
}
