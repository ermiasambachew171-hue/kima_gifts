<?php

namespace Database\Seeders;

use App\Models\Artist;
use App\Models\ArtistService;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductAttribute;
use App\Models\SurprisePackage;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class CatalogSeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['Flowers & Bouquets', 'flowers-bouquets', '/images/red-rose-bouquet.jpg'],
            ['Cakes & Bakery', 'cakes-bakery', '/images/birthday-cake.jpg'],
            ['Perfumes & Cosmetics', 'perfumes-cosmetics', '/images/perfume-set.jpg'],
            ['Chocolates & Sweets', 'chocolates-sweets', '/images/chocolate-gift-box.jpg'],
            ['Electronics & Gadgets', 'electronics-gadgets', '/images/headphones.jpg'],
            ['Fashion & Accessories', 'fashion-accessories', '/images/handbag.jpg'],
        ];

        foreach ($categories as $index => [$name, $slug, $image]) {
            Category::updateOrCreate(['slug' => $slug], [
                'name' => $name,
                'description' => "Thoughtfully selected {$name} for life's meaningful moments.",
                'image_path' => $image,
                'sort_order' => $index + 1,
                'is_active' => true,
            ]);
        }

        $packages = [
            ['Standard Surprise', 'standard-surprise', 'standard', 'Beautifully simple. Thoughtfully delivered.', 500, 9, false],
            ['VIP Surprise', 'vip-surprise', 'vip', 'A memorable moment with an Ethiopian artist.', 2500, 45, true],
            ['VVIP Surprise', 'vvip-surprise', 'vvip', 'An exclusive celebration, directed around them.', 7500, 135, false],
        ];
        $occasionServices = [
            'standard-surprise' => ['Delivery person only', 'Premium gift packaging', 'Handwritten letter', 'Delivery photo proof'],
            'vip-surprise' => ['Celebrity greeting or performance', 'Luxury gift packaging', 'Handwritten letter', 'Photo and video capture'],
            'vvip-surprise' => ['Dedicated event coordinator', 'Full celebrity appearance', 'Custom packaging and decoration', 'Premium photo and film coverage'],
        ];

        foreach ($packages as [$name, $slug, $tier, $tagline, $etb, $usd, $popular]) {
            SurprisePackage::updateOrCreate(['slug' => $slug], [
                'name' => $name, 'package_type' => 'service_tier', 'tier_level' => $tier, 'tagline' => $tagline,
                'description' => $tagline, 'price_etb' => $etb, 'price_usd' => $usd,
                'occasion_services' => $occasionServices[$slug],
                'is_popular' => $popular, 'is_active' => true,
            ]);
        }

        $products = [
            ['Red Rose Gift Box', 'red-rose-gift-box', 'flowers-bouquets', 'KG-FLW-001', 1650, 29.99, 1950, 34.99, '/images/red-rose-gift-box.jpg', 'Fresh roses and premium chocolates in an elegant keepsake box.'],
            ['Red Rose Bouquet', 'red-rose-bouquet', 'flowers-bouquets', 'KG-FLW-002', 1850, 32, null, null, '/images/red-rose-bouquet.jpg', 'Two dozen fresh red roses, wrapped by hand with a gold ribbon.'],
            ['Celebration Birthday Cake', 'celebration-birthday-cake', 'cakes-bakery', 'KG-CAK-001', 1950, 34, null, null, '/images/birthday-cake.jpg', 'Ivory cream, white chocolate drip, and fresh seasonal berries.'],
            ['Chocolate Gift Box', 'chocolate-gift-box', 'chocolates-sweets', 'KG-CHO-001', 900, 16, null, null, '/images/chocolate-gift-box.jpg', 'Assorted fine chocolates in a reusable black and gold gift box.'],
            ['Luxury Perfume Set', 'luxury-perfume-set', 'perfumes-cosmetics', 'KG-PER-001', 1750, 31, null, null, '/images/perfume-set.jpg', 'A refined fragrance collection for their everyday rituals.'],
            ['Cuddly Teddy Bear', 'cuddly-teddy-bear', 'fashion-accessories', 'KG-FAS-001', 750, 13, null, null, '/images/teddy-bear.jpg', 'A soft keepsake companion tied with a deep red satin bow.'],
            ['Wireless Headphones', 'wireless-headphones', 'electronics-gadgets', 'KG-ELE-001', 2750, 49, null, null, '/images/headphones.jpg', 'Immersive sound and all-day comfort in a luxury gift box.'],
            ['Leather Handbag', 'leather-handbag', 'fashion-accessories', 'KG-FAS-002', 2200, 39, null, null, '/images/handbag.jpg', 'Structured everyday elegance with polished gold hardware.'],
        ];

        foreach ($products as [$name, $slug, $category, $sku, $etb, $usd, $oldEtb, $oldUsd, $image, $description]) {
            $product = Product::updateOrCreate(['slug' => $slug], [
                'category_id' => Category::where('slug', $category)->value('id'),
                'name' => $name, 'sku' => $sku, 'short_description' => $description,
                'description' => $description.' Every Kima gift is quality checked, carefully packaged, and delivered with a personal touch across Ethiopia.',
                'price_etb' => $oldEtb ?: $etb,
                'price_usd' => $oldUsd ?: $usd,
                'discount_price_etb' => $oldEtb ? $etb : null,
                'discount_price_usd' => $oldUsd ? $usd : null,
                'procurement_cost_etb' => round($etb * 0.58, 2),
                'procurement_cost_usd' => round($usd * 0.58, 2),
                'stock_quantity' => 25, 'average_rating' => 4.8, 'reviews_count' => 24,
                'is_featured' => true, 'is_active' => true,
                'occasions' => ['Birthday', 'Anniversary', 'Holiday', 'Special Occasion'],
                'gallery' => [$image],
            ]);

            if ($slug === 'red-rose-gift-box') {
                $this->addOptions($product, 'Flower Count', true, [['12 Roses', 0, 0], ['24 Roses', 500, 9], ['36 Roses', 1000, 18]]);
                $this->addOptions($product, 'Packaging', true, [['Classic Black', 0, 0], ['Luxury Gold', 350, 6]]);
            }

            if ($slug === 'celebration-birthday-cake') {
                $this->addOptions($product, 'Cake Flavor', true, [['Vanilla Berry', 0, 0], ['Red Velvet', 150, 3], ['Chocolate Fudge', 150, 3]]);
                $this->addOptions($product, 'Size', true, [['1 KG', 0, 0], ['2 KG', 850, 15]]);
            }
        }

        $artists = [
            ['Teddy Afa', 'teddy-afa', 'Teddy Afa', 'musician', '/images/ethiopian-artist.jpg', 3500, 63, ['Live Song Performance', 'Personal Greeting & Gift Handover', 'Full Event Appearance']],
            ['Lily Mehret', 'lily-mehret', 'Lily', 'musician', '/images/artist-lily.jpg', 3000, 54, ['Live Song Performance', 'Personal Greeting & Gift Handover']],
            ['Dawit Bekele', 'dawit-bekele', 'Dawit B.', 'comedian', '/images/artist-dawit.jpg', 2500, 45, ['Personalized Comedy Message', 'Full Event Appearance', 'Personal Greeting & Gift Handover']],
        ];

        $newArtistIds = [];
        foreach ($artists as [$name, $slug, $stage, $role, $avatar, $etb, $usd, $services]) {
            $artist = Artist::updateOrCreate(['slug' => $slug], [
                'name' => $name, 'stage_name' => $stage, 'role_type' => $role,
                'bio' => "{$name} creates warm, memorable experiences with a distinctly Ethiopian spirit. Available for personalized greetings, intimate performances, and full celebration appearances.",
                'avatar_path' => $avatar, 'participation_fee_etb' => $etb,
                'participation_fee_usd' => $usd, 'available_services' => $services,
                'is_available' => true, 'is_featured' => true,
            ]);
            if ($artist->wasRecentlyCreated) {
                $newArtistIds[] = $artist->id;
            }

            if ($slug === 'teddy-afa') {
                $unavailableDate = now()->addDays(3)->toDateString();
                $unavailability = $artist->unavailabilities()
                    ->whereDate('unavailable_date', $unavailableDate)
                    ->first();
                if ($unavailability) {
                    $unavailability->update(['reason' => 'Previously scheduled performance']);
                } else {
                    $artist->unavailabilities()->create([
                        'unavailable_date' => $unavailableDate,
                        'reason' => 'Previously scheduled performance',
                    ]);
                }
            }
        }

        $this->syncArtistServicePricing($newArtistIds);
    }

    private function syncArtistServicePricing(array $newArtistIds = []): void
    {
        $services = [];
        $newArtistIds = array_fill_keys($newArtistIds, true);
        foreach (Artist::query()->orderBy('id')->get() as $artist) {
            // Existing artists may have changed their legacy service list.
            // Only seed new artists' initial offers; reseeding must not undo
            // deliberate offer additions, deletions, prices, or active flags.
            $legacyServices = isset($newArtistIds[$artist->id])
                ? ($artist->available_services ?? [])
                : $artist->serviceOffers()->with('service')->get()
                    ->map(fn ($offer) => $offer->service?->name)
                    ->filter()
                    ->values()
                    ->all();
            foreach (array_values($legacyServices) as $index => $name) {
                if (! is_string($name) || trim($name) === '') {
                    continue;
                }
                $name = trim($name);
                $key = Str::lower($name);
                if (! isset($services[$key])) {
                    $service = ArtistService::query()->whereRaw('LOWER(name) = ?', [$key])->first();
                    if (! $service) {
                        $baseSlug = Str::slug($name) ?: 'artist-service-'.substr(hash('sha256', $key), 0, 12);
                        $slug = $baseSlug;
                        $suffix = 2;
                        while (ArtistService::query()->where('slug', $slug)->exists()) {
                            $slug = $baseSlug.'-'.$suffix++;
                        }
                        $service = ArtistService::create([
                            'name' => $name, 'slug' => $slug,
                            'sort_order' => ArtistService::query()->count(), 'is_active' => true,
                        ]);
                    }
                    $services[$key] = $service;
                }

                // firstOrCreate is intentional: reseeding must not overwrite
                // an administrator's individual price or active flag.
                $artist->serviceOffers()->firstOrCreate(
                    ['artist_service_id' => $services[$key]->id],
                    [
                        'price_etb' => (float) $artist->participation_fee_etb,
                        'price_usd' => (float) $artist->participation_fee_usd,
                        'sort_order' => $index,
                        'is_active' => true,
                    ],
                );
            }
        }

        $defaults = [
            'vip' => 'personal greeting & gift handover',
            'vvip' => 'live song performance',
        ];
        $fallback = ArtistService::query()->orderBy('sort_order')->orderBy('id')->first();
        foreach (SurprisePackage::query()->serviceTiers()->whereIn('tier_level', ['vip', 'vvip'])->get() as $tier) {
            if ($tier->default_artist_service_id !== null) {
                continue;
            }
            $key = $defaults[$tier->tier_level] ?? '';
            $tier->forceFill([
                'default_artist_service_id' => isset($services[$key]) ? $services[$key]->id : $fallback?->id,
            ])->save();
        }
    }

    private function addOptions(Product $product, string $name, bool $required, array $options): void
    {
        $attribute = ProductAttribute::updateOrCreate(
            ['product_id' => $product->id, 'name' => $name],
            ['is_required' => $required],
        );

        foreach ($options as [$label, $etb, $usd]) {
            $attribute->options()->updateOrCreate(['label' => $label], [
                'extra_price_etb' => $etb, 'extra_price_usd' => $usd,
            ]);
        }
    }
}
