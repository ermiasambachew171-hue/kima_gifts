<?php

namespace App\Support;

use App\Models\Artist;
use App\Models\Category;
use App\Models\Occasion;
use App\Models\Order;
use App\Models\PackageAddon;
use App\Models\Product;
use App\Models\SavedRecipient;
use App\Models\SurprisePackage;
use App\Models\TestimonialShowcase;
use Illuminate\Support\Carbon;

class StorefrontData
{
    /** @return array<string, mixed> */
    public static function category(Category $category): array
    {
        return [
            'id' => $category->id,
            'name' => $category->name,
            'slug' => $category->slug,
            'description' => $category->description,
            'image' => Media::url($category->image_path),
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
            'featured' => (bool) $occasion->is_featured,
            'sortOrder' => (int) $occasion->sort_order,
            'packageCount' => $packages->count(),
            'startingPriceEtb' => $packages->isNotEmpty() ? (float) $packages->min('price_etb') : null,
            'startingPriceUsd' => $packages->isNotEmpty() ? (float) $packages->min('price_usd') : null,
        ];
    }

    /** @return array<string, mixed> */
    public static function occasionCatalog(Occasion $occasion): array
    {
        return self::occasion($occasion) + [
            'productIds' => $occasion->products->modelKeys(),
            'packageIds' => $occasion->packages->modelKeys(),
            'addonIds' => $occasion->addons->modelKeys(),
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
        ];
    }

    /** @return array<string, mixed> */
    public static function package(SurprisePackage $package): array
    {
        return [
            'id' => $package->id,
            'slug' => $package->slug,
            'name' => $package->name,
            'tier' => (string) $package->tier_level,
            'tagline' => $package->tagline,
            'description' => $package->description,
            'priceEtb' => (float) $package->price_etb,
            'priceUsd' => (float) $package->price_usd,
            'includedServices' => $package->included_services ?? [],
            'requiresArtist' => (bool) $package->requires_artist,
            'popular' => (bool) $package->is_popular,
        ];
    }

    /** @return array<string, mixed> */
    public static function addon(PackageAddon $addon): array
    {
        return [
            'id' => $addon->id,
            'name' => $addon->name,
            'description' => $addon->description,
            'priceEtb' => (float) $addon->price_etb,
            'priceUsd' => (float) $addon->price_usd,
            'applicableTiers' => $addon->applicable_tiers ?? [],
        ];
    }

    /** @return array<string, mixed> */
    public static function artist(Artist $artist): array
    {
        return [
            'id' => $artist->id,
            'slug' => $artist->slug,
            'name' => $artist->name,
            'stageName' => $artist->stage_name,
            'role' => $artist->role_type,
            'bio' => $artist->bio,
            'avatar' => $artist->avatarUrl(),
            'previewVideoUrl' => $artist->preview_video_url,
            'feeEtb' => (float) $artist->participation_fee_etb,
            'feeUsd' => (float) $artist->participation_fee_usd,
            'services' => $artist->available_services ?? [],
            'available' => (bool) $artist->is_available,
            'featured' => (bool) $artist->is_featured,
            'unavailableDates' => $artist->unavailabilities()
                ->whereDate('unavailable_date', '>=', now()->toDateString())
                ->orderBy('unavailable_date')
                ->pluck('unavailable_date')
                ->map(fn ($date): string => Carbon::parse($date)->toDateString())
                ->values()->all(),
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
        ];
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
        $data = [
            'orderNumber' => $order->order_number,
            'status' => $order->status->value,
            'statusLabel' => $order->status->label(),
            'paymentStatus' => $order->payment_status->value,
            'paymentMode' => in_array($order->payment_gateway, ['demo', 'manual'], true) ? $order->payment_gateway : 'chapa',
            'currency' => $order->currency,
            'total' => (float) $order->total_amount,
            'recipientName' => $order->recipient_name,
            'deliveryCity' => $order->delivery_city,
            'subCity' => $order->sub_city,
            'address' => $order->delivery_address,
            'landmark' => $order->nearby_landmark,
            'deliveryDate' => $order->delivery_date?->toDateString(),
            'deliveryTimeWindow' => $order->delivery_time_window,
            'giftMessage' => $order->greeting_card_message,
            'package' => $order->package?->name,
            'artistName' => $order->artist?->name,
            'artistAvatar' => $order->artist?->avatarUrl(),
            'artistBookingStatus' => $order->artist_booking_status->value,
            'artistService' => $order->artist_service,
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
        ];

        if (! $includePrivateDelivery) {
            unset($data['recipientName'], $data['address'], $data['landmark'], $data['giftMessage'], $data['artistAvatar']);
        }

        return $data;
    }
}
