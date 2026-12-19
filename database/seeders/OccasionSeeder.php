<?php

namespace Database\Seeders;

use App\Models\Artist;
use App\Models\Occasion;
use App\Models\PackageAddon;
use App\Models\Product;
use App\Models\SurprisePackage;
use Illuminate\Database\Seeder;

class OccasionSeeder extends Seeder
{
    public function run(): void
    {
        $collections = [
            [
                'name' => 'Wedding', 'slug' => 'wedding', 'image' => '/images/hero-surprise.jpg', 'sort' => 1,
                'description' => 'Elegant gifts, coordinated packages, and personal artist moments for the couple and their families.',
                'products' => ['red-rose-gift-box', 'red-rose-bouquet', 'leather-handbag'],
                'packages' => ['vip-surprise', 'vvip-surprise'],
                'addons' => ['Handwritten Greeting Card', 'Reaction Photo & Video', 'Celebration Decoration'],
                'artists' => ['teddy-afa', 'lily-mehret'],
            ],
            [
                'name' => 'Holiday', 'slug' => 'holiday', 'image' => '/images/chocolate-gift-box.jpg', 'sort' => 2,
                'description' => 'Warm, ready-to-share gifts and simpler celebration options for holidays and family gatherings.',
                'products' => ['chocolate-gift-box', 'cuddly-teddy-bear', 'wireless-headphones', 'luxury-perfume-set'],
                'packages' => ['standard-surprise', 'vip-surprise'],
                'addons' => ['Handwritten Greeting Card', 'Reaction Photo & Video', 'Premium Chocolate Box'],
                'artists' => ['dawit-bekele', 'lily-mehret'],
            ],
            [
                'name' => 'Birthday', 'slug' => 'birthday', 'image' => '/images/birthday-cake.jpg', 'sort' => 3,
                'description' => 'Cakes, keepsakes, and artist-assisted surprises for birthdays at every age.',
                'products' => ['celebration-birthday-cake', 'cuddly-teddy-bear', 'chocolate-gift-box', 'wireless-headphones'],
                'packages' => ['standard-surprise', 'vip-surprise', 'vvip-surprise'],
                'addons' => ['Handwritten Greeting Card', 'Reaction Photo & Video', 'Celebration Decoration', 'Premium Chocolate Box'],
                'artists' => ['teddy-afa', 'lily-mehret', 'dawit-bekele'],
            ],
            [
                'name' => 'Anniversary', 'slug' => 'anniversary', 'image' => '/images/red-rose-bouquet.jpg', 'sort' => 4,
                'description' => 'Romantic flowers, thoughtful keepsakes, and intimate performances for your shared story.',
                'products' => ['red-rose-gift-box', 'red-rose-bouquet', 'luxury-perfume-set', 'leather-handbag'],
                'packages' => ['vip-surprise', 'vvip-surprise'],
                'addons' => ['Handwritten Greeting Card', 'Reaction Photo & Video', 'Celebration Decoration'],
                'artists' => ['teddy-afa', 'lily-mehret'],
            ],
        ];

        foreach ($collections as $collection) {
            $occasion = Occasion::firstOrCreate(['slug' => $collection['slug']], [
                'name' => $collection['name'],
                'description' => $collection['description'],
                'image_path' => $collection['image'],
                'sort_order' => $collection['sort'],
                'is_featured' => true,
                'is_active' => true,
            ]);

            // Seeding adds the starter collection once; later admin edits win.
            if (! $occasion->wasRecentlyCreated) {
                continue;
            }

            $occasion->products()->sync(Product::query()->whereIn('slug', $collection['products'])->pluck('id'));
            $occasion->packages()->sync(SurprisePackage::query()->whereIn('slug', $collection['packages'])->pluck('id'));
            $occasion->addons()->sync(PackageAddon::query()->whereIn('name', $collection['addons'])->pluck('id'));
            $occasion->artists()->sync(Artist::query()->whereIn('slug', $collection['artists'])->pluck('id'));
        }
    }
}
