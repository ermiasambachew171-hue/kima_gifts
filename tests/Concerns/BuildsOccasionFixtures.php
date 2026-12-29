<?php

namespace Tests\Concerns;

use App\Enums\ArtistBookingStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Artist;
use App\Models\ArtistService;
use App\Models\Category;
use App\Models\Occasion;
use App\Models\Order;
use App\Models\Product;
use App\Models\SurprisePackage;
use Illuminate\Support\Str;

trait BuildsOccasionFixtures
{
    /** @param array<string, mixed> $attributes */
    protected function fixtureProduct(array $attributes = []): Product
    {
        $category = Category::firstOrCreate(['slug' => 'fixture-gifts'], [
            'name' => 'Fixture Gifts', 'description' => 'Test gifts', 'is_active' => true,
        ]);
        $slug = $attributes['slug'] ?? 'fixture-gift-'.Str::lower(Str::random(10));

        return Product::create(array_merge([
            'category_id' => $category->id,
            'name' => 'Fixture Gift', 'slug' => $slug, 'sku' => strtoupper($slug),
            'short_description' => 'Fixture gift', 'description' => 'Fixture gift',
            'price_etb' => 1000, 'price_usd' => 20,
            'procurement_cost_etb' => 400, 'procurement_cost_usd' => 8,
            'stock_quantity' => 20, 'is_active' => true,
            'gallery' => ['/images/red-rose-bouquet.jpg'],
        ], $attributes));
    }

    /** @param array<string, mixed> $attributes */
    protected function fixturePackage(
        string $type = 'gift_bundle',
        ?string $tierLevel = null,
        array $attributes = [],
    ): SurprisePackage {
        $slug = $attributes['slug'] ?? 'fixture-'.str_replace('_', '-', $type).'-'.Str::lower(Str::random(10));
        $defaultService = $attributes['default_artist_service'] ?? null;
        unset($attributes['default_artist_service']);
        $requiresArtist = $type === 'service_tier' && in_array($tierLevel, ['vip', 'vvip'], true);

        $package = SurprisePackage::create(array_merge([
            'name' => $type === 'gift_bundle' ? 'Fixture Gift Bundle' : 'Fixture Service Tier',
            'slug' => $slug,
            'package_type' => $type,
            'tier_level' => $type === 'service_tier' ? $tierLevel : null,
            'tagline' => 'Fixture tagline', 'description' => 'Fixture description',
            'price_etb' => $type === 'gift_bundle' ? 1000 : 500,
            'price_usd' => $type === 'gift_bundle' ? 18 : 9,
            'delivery_fee_etb' => $type === 'gift_bundle' ? 100 : 0,
            'delivery_fee_usd' => $type === 'gift_bundle' ? 2 : 0,
            'occasion_services' => $type === 'service_tier' ? ['Included service'] : null,
            'is_popular' => false, 'is_active' => true,
        ], $attributes));

        if ($requiresArtist && ! isset($attributes['default_artist_service_id'])) {
            $service = is_string($defaultService)
                ? $this->fixtureArtistService($defaultService)
                : $this->fixtureArtistService('Live Song');
            $package->forceFill(['default_artist_service_id' => $service->id])->save();
        }

        return $package;
    }

    /**
     * @param array<string, mixed> $attributes
     * @param array<int, int> $productIds
     * @param array<int, int> $packageIds
     * @param array<int, int> $artistIds
     */
    protected function fixtureOccasion(
        array $attributes = [],
        array $productIds = [],
        array $packageIds = [],
        array $artistIds = [],
    ): Occasion {
        $slug = $attributes['slug'] ?? 'fixture-occasion-'.Str::lower(Str::random(10));
        $occasion = Occasion::create(array_merge([
            'name' => 'Fixture Occasion', 'slug' => $slug, 'description' => 'Fixture occasion',
            'sort_order' => 1, 'is_featured' => true, 'is_active' => true,
        ], $attributes));
        $occasion->products()->sync($productIds);
        $occasion->packages()->sync($packageIds);
        $occasion->artists()->sync($artistIds);

        return $occasion;
    }

    /** @param array<string, mixed> $attributes */
    protected function fixtureArtistService(string $name, array $attributes = []): ArtistService
    {
        $existing = ArtistService::query()->whereRaw('LOWER(name) = ?', [Str::lower($name)])->first();
        if ($existing) {
            return $existing;
        }
        $baseSlug = Str::slug($name) ?: 'artist-service';
        $slug = $baseSlug;
        while (ArtistService::query()->where('slug', $slug)->exists()) {
            $slug = $baseSlug.'-'.Str::lower(Str::random(6));
        }

        return ArtistService::create(array_merge([
            'name' => $name, 'slug' => $slug,
            'sort_order' => ArtistService::query()->count(), 'is_active' => true,
        ], $attributes));
    }

    /** @param array<string, mixed> $attributes */
    protected function fixtureArtist(array $attributes = []): Artist
    {
        $slug = $attributes['slug'] ?? 'fixture-artist-'.Str::lower(Str::random(10));
        $offers = $attributes['service_offers'] ?? null;
        unset($attributes['service_offers']);
        $services = $attributes['available_services'] ?? ['Live Song'];
        $artist = Artist::create(array_merge([
            'name' => 'Fixture Artist', 'slug' => $slug, 'role_type' => 'musician',
            'bio' => 'Fixture artist biography',
            'participation_fee_etb' => 3500, 'participation_fee_usd' => 63,
            'available_services' => $services, 'is_available' => true, 'is_featured' => false,
        ], $attributes));

        $offers ??= array_map(fn (string $name): array => ['name' => $name], array_values($services ?? []));
        foreach (array_values($offers) as $index => $offer) {
            if (is_string($offer)) {
                $offer = ['name' => $offer];
            }
            if (! is_array($offer)) {
                continue;
            }
            $service = isset($offer['service_id'])
                ? ArtistService::query()->findOrFail($offer['service_id'])
                : (blank($offer['name'] ?? null) ? null : $this->fixtureArtistService((string) $offer['name']));
            if (! $service) {
                continue;
            }
            $artist->serviceOffers()->create([
                'artist_service_id' => $service->id,
                'price_etb' => $offer['price_etb'] ?? $artist->participation_fee_etb,
                'price_usd' => $offer['price_usd'] ?? $artist->participation_fee_usd,
                'sort_order' => $offer['sort_order'] ?? $index,
                'is_active' => $offer['is_active'] ?? true,
            ]);
        }

        return $artist;
    }

    /** @param array<string, mixed> $attributes */
    protected function fixtureOrder(array $attributes = []): Order
    {
        $bundle = isset($attributes['surprise_package_id'])
            ? SurprisePackage::query()->findOrFail($attributes['surprise_package_id'])
            : SurprisePackage::giftBundles()->first();
        if (! $bundle) {
            $bundle = $this->fixturePackage();
        }

        $occasion = isset($attributes['occasion_id'])
            ? Occasion::query()->findOrFail($attributes['occasion_id'])
            : $bundle->occasions()->first();
        if (! $occasion) {
            $occasion = $this->fixtureOccasion(packageIds: [$bundle->id]);
        } else {
            $occasion->packages()->syncWithoutDetaching([$bundle->id]);
        }

        if (isset($attributes['service_package_id'])) {
            $tier = SurprisePackage::query()->findOrFail($attributes['service_package_id']);
        } elseif (isset($attributes['artist_id'])) {
            $tier = SurprisePackage::serviceTiers()->whereIn('tier_level', ['vip', 'vvip'])->first()
                ?: $this->fixturePackage('service_tier', 'vip');
        } else {
            $tier = SurprisePackage::serviceTiers()->where('tier_level', 'standard')->first()
                ?: $this->fixturePackage('service_tier', 'standard');
        }

        $artist = isset($attributes['artist_id']) ? Artist::query()->with('serviceOffers.service')->find($attributes['artist_id']) : null;
        $artistRequired = $tier->requiresArtist();
        $artistServiceName = $attributes['artist_service']
            ?? $artist?->serviceOffers->first()?->service?->name
            ?? $artist?->available_services[0]
            ?? null;
        $artistOffer = $artist?->serviceOffers->first(
            fn ($offer): bool => strcasecmp((string) $offer->service?->name, (string) $artistServiceName) === 0,
        );
        $serviceDelivery = (float) ($attributes['service_delivery_fee'] ?? $tier->delivery_fee_etb);
        $bundleDelivery = (float) ($attributes['bundle_delivery_fee'] ?? (array_key_exists('delivery_fee', $attributes)
            ? (float) $attributes['delivery_fee'] - $serviceDelivery
            : $bundle->delivery_fee_etb));
        $defaults = [
            'order_number' => 'KG-FIXTURE-'.Str::upper(Str::random(10)),
            'buyer_mode' => 'local', 'buyer_name' => 'Test Buyer',
            'buyer_email' => 'buyer@example.com', 'buyer_phone' => '+251911000000',
            'buyer_country' => 'Ethiopia', 'buyer_city' => 'Addis Ababa',
            'recipient_name' => 'Test Recipient', 'recipient_phone' => '+251922000000',
            'delivery_city' => 'Addis Ababa', 'sub_city' => 'Bole',
            'delivery_address' => 'Test address',
            'delivery_date' => now()->addDay()->toDateString(),
            'delivery_time_window' => '10:00 - 12:00',
            'occasion_id' => $occasion->id,
            'surprise_package_id' => $bundle->id,
            'service_package_id' => $tier->id,
            'artist_id' => $artistRequired ? $artist?->id : null,
            'artist_booking_status' => $artistRequired && $artist
                ? ArtistBookingStatus::Pending
                : ArtistBookingStatus::NotRequired,
            'artist_service' => $artistRequired && $artist ? $artistServiceName : null,
            'artist_service_id' => $artistRequired && $artist ? $artistOffer?->artist_service_id : null,
            'artist_service_reference' => $artistRequired && $artist ? $artistOffer?->service?->slug : null,
            'currency' => 'ETB', 'subtotal' => 2400,
            'package_fee' => (float) $bundle->price_etb,
            'service_fee' => (float) $tier->price_etb,
            'artist_fee' => $artistRequired && $artist
                ? (float) ($artistOffer?->price_etb ?? $artist->participation_fee_etb)
                : 0,
            'delivery_fee' => (float) ($attributes['delivery_fee'] ?? $bundleDelivery + $serviceDelivery),
            'bundle_delivery_fee' => $bundleDelivery,
            'service_delivery_fee' => $serviceDelivery,
            'payment_gateway' => 'chapa',
            'payment_status' => PaymentStatus::Pending,
            'status' => OrderStatus::OrderReceived,
        ];
        $data = array_merge($defaults, $attributes);
        if (! array_key_exists('total_amount', $attributes)) {
            $data['total_amount'] = (float) $data['subtotal'] + (float) $data['package_fee']
                + (float) $data['service_fee'] + (float) $data['artist_fee'] + (float) $data['delivery_fee'];
        }

        return Order::create($data);
    }
}
