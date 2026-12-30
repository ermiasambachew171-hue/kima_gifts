<?php

namespace Database\Seeders;

use App\Models\Artist;
use App\Models\Occasion;
use App\Models\Product;
use App\Models\SurprisePackage;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class OccasionSeeder extends Seeder
{
    public function run(): void
    {
        $collections = [
            [
                'name' => 'Wedding', 'slug' => 'wedding', 'image' => '/images/hero-surprise.jpg', 'sort' => 1,
                'description' => 'Elegant gifts, coordinated bundles, and personal artist moments for the couple and their families.',
                'products' => ['red-rose-gift-box', 'red-rose-bouquet', 'leather-handbag'],
                'artists' => ['teddy-afa', 'lily-mehret'],
                'bundle' => [
                    'name' => 'Wedding Elegance Bundle', 'slug' => 'wedding-elegance-bundle',
                    'tagline' => 'Timeless flowers and a keepsake for the couple.',
                    'description' => 'A curated bouquet and leather keepsake, with configurable roses available as an extra.',
                    'etb' => 1200, 'usd' => 22, 'popular' => true,
                    'items' => [
                        ['red-rose-bouquet', 1, []],
                        ['leather-handbag', 1, []],
                    ],
                ],
            ],
            [
                'name' => 'Holiday', 'slug' => 'holiday', 'image' => '/images/chocolate-gift-box.jpg', 'sort' => 2,
                'description' => 'Warm, ready-to-share gifts and simpler celebration bundles for holidays and family gatherings.',
                'products' => ['chocolate-gift-box', 'cuddly-teddy-bear', 'wireless-headphones', 'luxury-perfume-set'],
                'artists' => ['dawit-bekele', 'lily-mehret'],
                'bundle' => [
                    'name' => 'Holiday Sharing Bundle', 'slug' => 'holiday-sharing-bundle',
                    'tagline' => 'Simple gifts for sharing the moment.',
                    'description' => 'Chocolates and a cuddly keepsake, with additional holiday gifts available separately.',
                    'etb' => 600, 'usd' => 11, 'popular' => false,
                    'items' => [
                        ['chocolate-gift-box', 1, []],
                        ['cuddly-teddy-bear', 1, []],
                    ],
                ],
            ],
            [
                'name' => 'Birthday', 'slug' => 'birthday', 'image' => '/images/birthday-cake.jpg', 'sort' => 3,
                'description' => 'Cakes, keepsakes, and artist-assisted surprise bundles for birthdays at every age.',
                'products' => ['celebration-birthday-cake', 'cuddly-teddy-bear', 'chocolate-gift-box', 'wireless-headphones'],
                'artists' => ['teddy-afa', 'lily-mehret', 'dawit-bekele'],
                'bundle' => [
                    'name' => 'Birthday Celebration Bundle', 'slug' => 'birthday-celebration-bundle',
                    'tagline' => 'A cake and keepsake ready for their day.',
                    'description' => 'A one-kilogram vanilla berry cake and teddy bear, with chocolates and headphones available as extras.',
                    'etb' => 800, 'usd' => 14, 'popular' => true,
                    'items' => [
                        ['celebration-birthday-cake', 1, ['Cake Flavor' => 'Vanilla Berry', 'Size' => '1 KG']],
                        ['cuddly-teddy-bear', 1, []],
                    ],
                ],
            ],
            [
                'name' => 'Anniversary', 'slug' => 'anniversary', 'image' => '/images/red-rose-bouquet.jpg', 'sort' => 4,
                'description' => 'Romantic flowers, thoughtful keepsake bundles, and intimate performances for your shared story.',
                'products' => ['red-rose-gift-box', 'red-rose-bouquet', 'luxury-perfume-set', 'leather-handbag'],
                'artists' => ['teddy-afa', 'lily-mehret'],
                'bundle' => [
                    'name' => 'Anniversary Romance Bundle', 'slug' => 'anniversary-romance-bundle',
                    'tagline' => 'Classic romance with a personal fragrance.',
                    'description' => 'A twelve-rose gift box in classic packaging and a luxury perfume set, with more romantic gifts available separately.',
                    'etb' => 1000, 'usd' => 18, 'popular' => true,
                    'items' => [
                        ['red-rose-gift-box', 1, ['Flower Count' => '12 Roses', 'Packaging' => 'Classic Black']],
                        ['luxury-perfume-set', 1, []],
                    ],
                ],
            ],
        ];

        DB::transaction(function () use ($collections): void {
            foreach ($collections as $collection) {
                $occasion = Occasion::firstOrCreate(['slug' => $collection['slug']], [
                    'name' => $collection['name'],
                    'description' => $collection['description'],
                    'image_path' => $collection['image'],
                    'sort_order' => $collection['sort'],
                    'is_featured' => true,
                    'is_active' => true,
                ]);

                // Starter assignments are installed once; later admin edits win.
                if (! $occasion->wasRecentlyCreated) {
                    continue;
                }

                $products = Product::query()->whereIn('slug', $collection['products'])->get()->keyBy('slug');
                $occasion->products()->sync($products->modelKeys());
                $occasion->artists()->sync(Artist::query()->whereIn('slug', $collection['artists'])->pluck('id'));

                $record = $collection['bundle'];
                $bundle = SurprisePackage::firstOrCreate(['slug' => $record['slug']], [
                    'name' => $record['name'],
                    'package_type' => 'gift_bundle',
                    'tier_level' => null,
                    'tagline' => $record['tagline'],
                    'description' => $record['description'],
                    'price_etb' => $record['etb'],
                    'price_usd' => $record['usd'],
                    'delivery_fee_etb' => (float) config('kima.delivery_fee.ETB', 100),
                    'delivery_fee_usd' => (float) config('kima.delivery_fee.USD', 2),
                    'occasion_services' => null,
                    'is_popular' => $record['popular'],
                    'is_active' => true,
                ]);

                if ($bundle->wasRecentlyCreated) {
                    foreach ($record['items'] as [$slug, $quantity, $optionLabels]) {
                        $product = $products->get($slug) ?? Product::query()->where('slug', $slug)->firstOrFail();
                        $bundle->items()->create([
                            'product_id' => $product->id,
                            'quantity' => $quantity,
                            'selected_options' => $this->presetOptions($product, $optionLabels),
                        ]);
                    }
                }

                $occasion->packages()->sync([$bundle->id]);
            }
        });
    }

    /** @param array<string, string> $labels
     *  @return array<int, int>
     */
    private function presetOptions(Product $product, array $labels): array
    {
        $selected = [];
        foreach ($labels as $attributeName => $optionLabel) {
            $attribute = $product->attributes()->where('name', $attributeName)->firstOrFail();
            $option = $attribute->options()->where('label', $optionLabel)->firstOrFail();
            $selected[$attribute->id] = $option->id;
        }

        return $selected;
    }
}
