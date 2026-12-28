<?php

namespace Tests\Concerns;

use App\Enums\ArtistBookingStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Artist;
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

        return SurprisePackage::create(array_merge([
            'name' => $type === 'gift_bundle' ? 'Fixture Gift Bundle' : 'Fixture Service Tier',
            'slug' => $slug,
            'package_type' => $type,
            'tier_level' => $type === 'service_tier' ? $tierLevel : null,
            'tagline' => 'Fixture tagline', 'description' => 'Fixture description',
            'price_etb' => $type === 'gift_bundle' ? 1000 : 500,
            'price_usd' => $type === 'gift_bundle' ? 18 : 9,
            'occasion_services' => $type === 'service_tier' ? ['Included service'] : null,
            'is_popular' => false, 'is_active' => true,
        ], $attributes));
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
    protected function fixtureArtist(array $attributes = []): Artist
    {
        $slug = $attributes['slug'] ?? 'fixture-artist-'.Str::lower(Str::random(10));

        return Artist::create(array_merge([
            'name' => 'Fixture Artist', 'slug' => $slug, 'role_type' => 'musician',
            'bio' => 'Fixture artist biography',
            'participation_fee_etb' => 3500, 'participation_fee_usd' => 63,
            'available_services' => ['Live Song'], 'is_available' => true, 'is_featured' => false,
        ], $attributes));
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

        $artist = isset($attributes['artist_id']) ? Artist::query()->find($attributes['artist_id']) : null;
        $artistRequired = $tier->requiresArtist();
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
            'artist_service' => $artistRequired && $artist
                ? ($artist->available_services[0] ?? null)
                : null,
            'currency' => 'ETB', 'subtotal' => 2400,
            'package_fee' => (float) $bundle->price_etb,
            'service_fee' => (float) $tier->price_etb,
            'artist_fee' => $artistRequired && $artist ? (float) $artist->participation_fee_etb : 0,
            'delivery_fee' => 100,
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
