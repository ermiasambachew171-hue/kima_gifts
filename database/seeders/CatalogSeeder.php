<?php

namespace Database\Seeders;

use App\Models\Artist;
use App\Models\Category;
use App\Models\PackageAddon;
use App\Models\Product;
use App\Models\ProductAttribute;
use App\Models\SurprisePackage;
use Illuminate\Database\Seeder;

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
            ['Standard Surprise', 'standard-surprise', 'standard', 'Beautifully simple. Thoughtfully delivered.', 500, 9, ['Premium gift wrapping', 'Personalized greeting card', 'Delivery photo proof'], false, false],
            ['VIP Surprise', 'vip-surprise', 'vip', 'A memorable moment with an Ethiopian artist.', 2500, 45, ['Luxury gift presentation', 'Personal artist greeting', 'Live song or message', 'Photo and video proof'], true, true],
            ['VVIP Surprise', 'vvip-surprise', 'vvip', 'An exclusive celebration, directed around them.', 7500, 135, ['Dedicated event coordinator', 'Full artist appearance', 'Custom venue decoration', 'Premium photo and film coverage'], true, false],
        ];

        foreach ($packages as [$name, $slug, $tier, $tagline, $etb, $usd, $services, $artist, $popular]) {
            SurprisePackage::updateOrCreate(['slug' => $slug], [
                'name' => $name, 'tier_level' => $tier, 'tagline' => $tagline,
                'description' => $tagline, 'price_etb' => $etb, 'price_usd' => $usd,
                'included_services' => $services, 'requires_artist' => $artist,
                'is_popular' => $popular, 'is_active' => true,
            ]);
        }

        $addons = [
            ['Handwritten Greeting Card', 'A personal note, carefully handwritten and presented.', 150, 3],
            ['Reaction Photo & Video', 'Capture and share the recipient’s genuine reaction.', 300, 6],
            ['Celebration Decoration', 'Balloons, fresh flowers, and elegant event styling.', 800, 15],
            ['Premium Chocolate Box', 'An extra box of assorted fine chocolates.', 450, 8],
        ];

        foreach ($addons as [$name, $description, $etb, $usd]) {
            PackageAddon::updateOrCreate(['name' => $name], [
                'description' => $description, 'price_etb' => $etb, 'price_usd' => $usd,
                'applicable_tiers' => ['standard', 'vip', 'vvip'], 'is_active' => true,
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

        foreach ($artists as [$name, $slug, $stage, $role, $avatar, $etb, $usd, $services]) {
            $artist = Artist::updateOrCreate(['slug' => $slug], [
                'name' => $name, 'stage_name' => $stage, 'role_type' => $role,
                'bio' => "{$name} creates warm, memorable experiences with a distinctly Ethiopian spirit. Available for personalized greetings, intimate performances, and full celebration appearances.",
                'avatar_path' => $avatar, 'participation_fee_etb' => $etb,
                'participation_fee_usd' => $usd, 'available_services' => $services,
                'is_available' => true, 'is_featured' => true,
            ]);

            if ($slug === 'teddy-afa') {
                $artist->unavailabilities()->updateOrCreate(
                    ['unavailable_date' => now()->addDays(3)->toDateString()],
                    ['reason' => 'Previously scheduled performance'],
                );
            }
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
