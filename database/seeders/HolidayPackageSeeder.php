<?php

namespace Database\Seeders;

use App\Models\Artist;
use App\Models\Category;
use App\Models\Occasion;
use App\Models\Product;
use App\Models\ProductAttribute;
use App\Models\SurprisePackage;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class HolidayPackageSeeder extends Seeder
{
    private const STARTER_VERSION = 2;

    /**
     * Add the approved Basic, Gold, and Platinum Gena and Eid al-Fitr collections.
     * Existing records and later admin edits are deliberately left untouched.
     * A pristine legacy assignment is upgraded once; customized assignments win.
     * Prices and stock are starter values for admin review, not live quotes.
     */
    public function run(): void
    {
        DB::transaction(function (): void {
            $food = Category::firstOrCreate(['slug' => 'holiday-food-family'], [
                'name' => 'Holiday Food & Family Gifts',
                'description' => 'Shared holiday food and family gifts.',
                'name_am' => 'የበዓል ምግቦች እና የቤተሰብ ስጦታዎች',
                'description_am' => 'ለቤተሰብ ክብረ በዓል የሚሆኑ ምግቦች እና ስጦታዎች።',
                'image_path' => '/images/holiday-sheep.jpg',
                'sort_order' => 7,
                'is_active' => true,
            ]);
            $beverages = Category::firstOrCreate(['slug' => 'beverages'], [
                'name' => 'Beverages',
                'description' => 'Drinks for celebrating together.',
                'name_am' => 'መጠጦች',
                'description_am' => 'ለክብረ በዓሉ ጠረጴዛ የሚሆኑ መጠጦች።',
                'image_path' => '/images/holiday-beverage.jpg',
                'sort_order' => 8,
                'is_active' => true,
            ]);

            $products = [];
            foreach ($this->products() as $record) {
                $category = match ($record['category']) {
                    'food' => $food,
                    'beverages' => $beverages,
                    default => Category::query()->where('slug', $record['category'])->firstOrFail(),
                };
                $product = Product::firstOrCreate(['slug' => $record['slug']], [
                    'category_id' => $category->id,
                    'name' => $record['name'],
                    'name_am' => $record['name_am'],
                    'sku' => $record['sku'],
                    'short_description' => $record['description'],
                    'short_description_am' => $record['description_am'],
                    'description' => $record['description'],
                    'description_am' => $record['description_am'],
                    'price_etb' => $record['etb'],
                    'price_usd' => $record['usd'],
                    'procurement_cost_etb' => round($record['etb'] * 0.58, 2),
                    'procurement_cost_usd' => round($record['usd'] * 0.58, 2),
                    'stock_quantity' => 25,
                    'average_rating' => 0,
                    'reviews_count' => 0,
                    'is_featured' => false,
                    'is_active' => true,
                    'occasions' => $record['occasions'],
                    'occasions_am' => $record['occasions_am'],
                    'gallery' => [$record['image']],
                ]);
                $products[$record['slug']] = $product;

                if ($product->wasRecentlyCreated && $record['slug'] === 'holiday-celebration-cake') {
                    $attribute = ProductAttribute::create([
                        'product_id' => $product->id,
                        'name' => 'Cake Size',
                        'name_am' => 'የኬክ መጠን',
                        'is_required' => true,
                    ]);
                    foreach ([['1 KG', '1 ኪ.ግ', 0, 0], ['2 KG', '2 ኪ.ግ', 850, 15]] as [$label, $labelAm, $etb, $usd]) {
                        $attribute->options()->create([
                            'label' => $label,
                            'label_am' => $labelAm,
                            'extra_price_etb' => $etb,
                            'extra_price_usd' => $usd,
                        ]);
                    }
                }
            }

            $packages = [];
            foreach ($this->packages() as $record) {
                $package = SurprisePackage::firstOrCreate(['slug' => $record['slug']], [
                    'name' => $record['name'],
                    'name_am' => $record['name_am'],
                    'package_type' => 'gift_bundle',
                    'tier_level' => null,
                    'tagline' => $record['tagline'],
                    'tagline_am' => $record['tagline_am'],
                    'description' => $record['description'],
                    'description_am' => $record['description_am'],
                    'price_etb' => $record['etb'],
                    'price_usd' => $record['usd'],
                    'delivery_fee_etb' => (float) config('kima.delivery_fee.ETB', 100),
                    'delivery_fee_usd' => (float) config('kima.delivery_fee.USD', 2),
                    'occasion_services' => null,
                    'occasion_services_am' => null,
                    'is_popular' => $record['popular'],
                    'is_active' => true,
                ]);
                $packages[$record['slug']] = $package;

                if (! $package->wasRecentlyCreated) {
                    continue;
                }
                foreach ($record['items'] as [$slug, $quantity, $cakeSize]) {
                    $product = $products[$slug] ?? Product::query()->where('slug', $slug)->firstOrFail();
                    $options = [];
                    if ($cakeSize) {
                        $attribute = $product->attributes()->where('name', 'Cake Size')->firstOrFail();
                        $option = $attribute->options()->where('label', $cakeSize)->firstOrFail();
                        $options[$attribute->id] = $option->id;
                    }
                    $package->items()->create([
                        'product_id' => $product->id,
                        'quantity' => $quantity,
                        'selected_options' => $options,
                    ]);
                }
            }

            foreach ($this->occasions() as $record) {
                $occasion = Occasion::firstOrCreate(['slug' => $record['slug']], [
                    'name' => $record['name'],
                    'name_am' => $record['name_am'],
                    'description' => $record['description'],
                    'description_am' => $record['description_am'],
                    'image_path' => $record['image'],
                    'video_path' => '/media/kima-hero.mp4',
                    'sort_order' => $record['sort'],
                    'is_featured' => true,
                    'is_active' => true,
                ]);
                $isNew = $occasion->wasRecentlyCreated;
                $needsUpgrade = ! $isNew
                    && (int) $occasion->holiday_package_seed_version < self::STARTER_VERSION;
                if (! $isNew && ! $needsUpgrade) {
                    continue;
                }

                $packageIds = array_map(
                    fn (string $slug): int => $packages[$slug]->id,
                    $record['packages'],
                );
                if ($isNew) {
                    $occasion->products()->sync(Product::query()->whereIn('slug', $record['products'])->pluck('id'));
                    $occasion->packages()->sync($packageIds);
                    $occasion->artists()->sync(Artist::available()->pluck('id'));
                } else {
                    // Version 1 installed one legacy family bundle. Replace only
                    // that untouched assignment; any admin customization wins.
                    $assignedIds = DB::table('occasion_surprise_package')
                        ->where('occasion_id', $occasion->id)
                        ->pluck('surprise_package_id');
                    $legacy = SurprisePackage::query()->where('slug', $record['legacy_package'])->first();
                    if ($legacy && $assignedIds->count() === 1
                        && (int) $assignedIds->first() === $legacy->id) {
                        $occasion->packages()->sync($packageIds);
                    }
                }

                // Record that the upgrade was considered even when an admin's
                // customized assignment was intentionally left unchanged.
                $occasion->forceFill(['holiday_package_seed_version' => self::STARTER_VERSION])->save();
            }
        });
    }

    /** @return array<int, array<string, mixed>> */
    private function products(): array
    {
        return [
            ['slug' => 'holiday-sheep', 'name' => 'Holiday Sheep', 'name_am' => 'የበዓል በግ', 'sku' => 'KG-HOL-001', 'category' => 'food', 'etb' => 6500, 'usd' => 120, 'image' => '/images/holiday-sheep.jpg', 'description' => 'A carefully selected sheep for a shared holiday meal.', 'description_am' => 'ለጋራ የቤተሰብ የበዓል ምሳ በጥንቃቄ የተመረጠ በግ።', 'occasions' => ['Gena', 'Holiday'], 'occasions_am' => ['Gena' => 'ገና', 'Holiday' => 'በዓል']],
            ['slug' => 'holiday-hen', 'name' => 'Holiday Hen', 'name_am' => 'የበዓል ዶሮ', 'sku' => 'KG-HOL-002', 'category' => 'food', 'etb' => 1800, 'usd' => 32, 'image' => '/images/holiday-hen.jpg', 'description' => 'A farm-fresh hen for the family celebration.', 'description_am' => 'ለቤተሰብ ክብረ በዓል የተመረጠ ትኩስ ዶሮ።', 'occasions' => ['Gena', 'Eid al-Fitr', 'Holiday'], 'occasions_am' => ['Gena' => 'ገና', 'Eid al-Fitr' => 'ዒድ አል ፊጥር', 'Holiday' => 'በዓል']],
            ['slug' => 'farm-eggs-30', 'name' => 'Farm Eggs (30)', 'name_am' => 'የእርሻ እንቁላል (30)', 'sku' => 'KG-HOL-003', 'category' => 'food', 'etb' => 900, 'usd' => 16, 'image' => '/images/holiday-eggs.jpg', 'description' => 'Thirty fresh farm eggs, packed for safe delivery.', 'description_am' => 'ለደህንነቱ የተጠበቀ አደራረስ የታሸጉ ሰላሳ ትኩስ እንቁላል።', 'occasions' => ['Gena', 'Eid al-Fitr', 'Holiday'], 'occasions_am' => ['Gena' => 'ገና', 'Eid al-Fitr' => 'ዒድ አል ፊጥር', 'Holiday' => 'በዓል']],
            ['slug' => 'cooking-oil-5-litres', 'name' => 'Cooking Oil (5 Litres)', 'name_am' => 'የምግብ ዘይት (5 ሊትር)', 'sku' => 'KG-HOL-004', 'category' => 'food', 'etb' => 2400, 'usd' => 43, 'image' => '/images/holiday-oil.jpg', 'description' => 'One five-litre bottle of cooking oil for holiday cooking.', 'description_am' => 'ለበዓል ምግብ ዝግጅት የአምስት ሊትር የምግብ ዘይት።', 'occasions' => ['Gena', 'Eid al-Fitr', 'Holiday'], 'occasions_am' => ['Gena' => 'ገና', 'Eid al-Fitr' => 'ዒድ አል ፊጥር', 'Holiday' => 'በዓል']],
            ['slug' => 'holiday-celebration-cake', 'name' => 'Holiday Celebration Cake', 'name_am' => 'የበዓል ኬክ', 'sku' => 'KG-HOL-005', 'category' => 'cakes-bakery', 'etb' => 1950, 'usd' => 34, 'image' => '/images/birthday-cake.jpg', 'description' => 'A celebration cake with a choice of one or two kilograms.', 'description_am' => 'የአንድ ወይም የሁለት ኪሎ ግራም ምርጫ ያለው የክብረ በዓል ኬክ።', 'occasions' => ['Gena', 'Eid al-Fitr', 'Holiday'], 'occasions_am' => ['Gena' => 'ገና', 'Eid al-Fitr' => 'ዒድ አል ፊጥር', 'Holiday' => 'በዓል']],
            ['slug' => 'assorted-holiday-sweets', 'name' => 'Assorted Holiday Sweets', 'name_am' => 'የተለያዩ የበዓል ጣፋጮች', 'sku' => 'KG-HOL-006', 'category' => 'chocolates-sweets', 'etb' => 750, 'usd' => 14, 'image' => '/images/chocolate-gift-box.jpg', 'description' => 'A shareable box of sweets for guests and family.', 'description_am' => 'ለእንግዶች እና ለቤተሰብ የሚጋሩ ጣፋጮች ሳጥን።', 'occasions' => ['Gena', 'Eid al-Fitr', 'Holiday'], 'occasions_am' => ['Gena' => 'ገና', 'Eid al-Fitr' => 'ዒድ አል ፊጥር', 'Holiday' => 'በዓል']],
            ['slug' => 'celebration-beverage', 'name' => 'Celebration Beverage', 'name_am' => 'የክብረ በዓል መጠጥ', 'sku' => 'KG-HOL-007', 'category' => 'beverages', 'etb' => 600, 'usd' => 11, 'image' => '/images/holiday-beverage.jpg', 'description' => 'A chilled beverage to add to the holiday table.', 'description_am' => 'ለበዓሉ ጠረጴዛ የሚጨመር ቀዝቃዛ መጠጥ።', 'occasions' => ['Gena', 'Eid al-Fitr', 'Holiday'], 'occasions_am' => ['Gena' => 'ገና', 'Eid al-Fitr' => 'ዒድ አል ፊጥር', 'Holiday' => 'በዓል']],
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function packages(): array
    {
        return [
            [
                'slug' => 'gena-basic-bundle', 'name' => 'Gena / Christmas Basic Bundle', 'name_am' => 'የገና / የክርስቶስ ልደት መሠረታዊ ጥቅል',
                'tagline' => 'Simple holiday favorites for sharing.', 'tagline_am' => 'ለመጋራት ቀላል የበዓል ተወዳጅ ስጦታዎች።',
                'description' => 'Farm eggs, assorted sweets, and a chilled beverage for a simple Gena gathering.', 'description_am' => 'ለቀላል የገና ስብሰባ የእርሻ እንቁላል፣ የተለያዩ ጣፋጮች እና ቀዝቃዛ መጠጥ።',
                'etb' => 500, 'usd' => 9, 'popular' => false,
                'items' => [['farm-eggs-30', 1, null], ['assorted-holiday-sweets', 1, null], ['celebration-beverage', 1, null]],
            ],
            [
                'slug' => 'gena-gold-bundle', 'name' => 'Gena / Christmas Gold Bundle', 'name_am' => 'የገና / የክርስቶስ ልደት የወርቅ ጥቅል',
                'tagline' => 'A shared Ethiopian Christmas table, coordinated for you.', 'tagline_am' => 'የኢትዮጵያን የገና ጠረጴዛ ለእርስዎ እናስተባብራለን።',
                'description' => 'Preselected family foods and a one-kilogram cake, with room for extra sweets and drinks.', 'description_am' => 'ቅድመ የተመረጠ የቤተሰብ ምግቦች እና የአንድ ኪሎ ግራም ኬክ፣ ተጨማሪ ጣፋጮች እና መጠጦች ጋር።',
                'etb' => 1000, 'usd' => 18, 'popular' => true,
                'items' => [['holiday-sheep', 1, null], ['holiday-hen', 1, null], ['farm-eggs-30', 1, null], ['cooking-oil-5-litres', 1, null], ['holiday-celebration-cake', 1, '1 KG']],
            ],
            [
                'slug' => 'gena-platinum-bundle', 'name' => 'Gena / Christmas Platinum Bundle', 'name_am' => 'የገና / የክርስቶስ ልደት የፕላቲነም ጥቅል',
                'tagline' => 'A generous Gena table with every family favorite.', 'tagline_am' => 'ሁሉንም የቤተሰብ ተወዳጅ ምግቦች የያዘ ልዩ የገና ጠረጴዛ።',
                'description' => 'Family foods, extra eggs, a two-kilogram cake, sweets, and a beverage for a larger celebration.', 'description_am' => 'የቤተሰብ ምግቦች፣ ተጨማሪ እንቁላል፣ የሁለት ኪሎ ግራም ኬክ፣ ጣፋጮች እና መጠጥ ለትልቅ ክብረ በዓል።',
                'etb' => 2000, 'usd' => 36, 'popular' => true,
                'items' => [['holiday-sheep', 1, null], ['holiday-hen', 1, null], ['farm-eggs-30', 2, null], ['cooking-oil-5-litres', 1, null], ['holiday-celebration-cake', 1, '2 KG'], ['assorted-holiday-sweets', 1, null], ['celebration-beverage', 1, null]],
            ],
            [
                'slug' => 'eid-al-fitr-basic-bundle', 'name' => 'Eid al-Fitr Basic Bundle', 'name_am' => 'የዒድ አል ፊጥር መሠረታዊ ጥቅል',
                'tagline' => 'Eid essentials with a cake and chilled drinks.', 'tagline_am' => 'ኬክ እና ቀዝቃዛ መጠጥ የያዘ የዒድ መሠረታዊ ዝግጅት።',
                'description' => 'Farm eggs, a one-kilogram celebration cake, and a beverage for an intimate Eid gathering.', 'description_am' => 'ለቀረበ የዒድ ስብሰባ የእርሻ እንቁላል፣ የአንድ ኪሎ ግራም የክብረ በዓል ኬክ እና መጠጥ።',
                'etb' => 500, 'usd' => 9, 'popular' => false,
                'items' => [['farm-eggs-30', 1, null], ['holiday-celebration-cake', 1, '1 KG'], ['celebration-beverage', 1, null]],
            ],
            [
                'slug' => 'eid-al-fitr-gold-bundle', 'name' => 'Eid al-Fitr Gold Bundle', 'name_am' => 'የዒድ አል ፊጥር የወርቅ ጥቅል',
                'tagline' => 'A generous Eid table with family favorites.', 'tagline_am' => 'ለዒድ የቤተሰብ ተወዳጅ ምግቦች።',
                'description' => 'Family food, a two-kilogram cake, sweets, and a beverage, with additional gifts welcome.', 'description_am' => 'የቤተሰብ ምግብ፣ የሁለት ኪሎ ኬክ፣ ጣፋጮች እና መጠጥ፣ ተጨማሪ ስጦታዎች ጋር።',
                'etb' => 1200, 'usd' => 22, 'popular' => true,
                'items' => [['holiday-hen', 1, null], ['farm-eggs-30', 2, null], ['cooking-oil-5-litres', 1, null], ['holiday-celebration-cake', 1, '2 KG'], ['assorted-holiday-sweets', 1, null], ['celebration-beverage', 1, null]],
            ],
            [
                'slug' => 'eid-al-fitr-platinum-bundle', 'name' => 'Eid al-Fitr Platinum Bundle', 'name_am' => 'የዒድ አል ፊጥር የፕላቲነም ጥቅል',
                'tagline' => 'An abundant Eid table with chocolate gifts.', 'tagline_am' => 'የቾኮሌት ስጦታዎችን የያዘ ልዩ የዒድ ጠረጴዛ።',
                'description' => 'Family food, extra eggs, a two-kilogram cake, sweets, a beverage, and a premium chocolate gift box.', 'description_am' => 'የቤተሰብ ምግብ፣ ተጨማሪ እንቁላል፣ የሁለት ኪሎ ግራም ኬክ፣ ጣፋጮች፣ መጠጥ እና ፕሪሚየም የቾኮሌት ስጦታ ሳጥን።',
                'etb' => 2000, 'usd' => 36, 'popular' => true,
                'items' => [['holiday-hen', 1, null], ['farm-eggs-30', 2, null], ['cooking-oil-5-litres', 1, null], ['holiday-celebration-cake', 1, '2 KG'], ['assorted-holiday-sweets', 1, null], ['celebration-beverage', 1, null], ['chocolate-gift-box', 1, null]],
            ],
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function occasions(): array
    {
        return [
            [
                'slug' => 'gena',
                'packages' => ['gena-basic-bundle', 'gena-gold-bundle', 'gena-platinum-bundle'],
                'legacy_package' => 'gena-christmas-package',
                'name' => 'Gena / Christmas', 'name_am' => 'ገና / ክርስቶስ ልደት',
                'description' => 'An Orthodox Christmas collection with family foods, cake, and three configurable holiday gift bundles.',
                'description_am' => 'የኦርቶዶክስ የክርስቶስ ልደት ምግቦች፣ ኬክ እና ሦስት የሚዋቀሩ የበዓል ስጦታ ጥቅሎች።',
                'image' => '/images/gena-poster.jpg', 'sort' => 5,
                'products' => ['holiday-sheep', 'holiday-hen', 'farm-eggs-30', 'cooking-oil-5-litres', 'holiday-celebration-cake', 'assorted-holiday-sweets', 'celebration-beverage', 'chocolate-gift-box', 'celebration-birthday-cake'],
            ],
            [
                'slug' => 'eid-al-fitr',
                'packages' => ['eid-al-fitr-basic-bundle', 'eid-al-fitr-gold-bundle', 'eid-al-fitr-platinum-bundle'],
                'legacy_package' => 'eid-al-fitr-family-package',
                'name' => 'Eid al-Fitr', 'name_am' => 'ዒድ አል ፊጥር',
                'description' => 'A Muslim holiday collection with shared food, sweets, beverages, and three configurable family gift bundles.',
                'description_am' => 'የሙስሊም የበዓል ምግቦች፣ ጣፋጮች፣ መጠጦች እና ሦስት የሚዋቀሩ የቤተሰብ ስጦታ ጥቅሎች።',
                'image' => '/images/eid-poster.jpg', 'sort' => 6,
                'products' => ['holiday-hen', 'farm-eggs-30', 'cooking-oil-5-litres', 'holiday-celebration-cake', 'assorted-holiday-sweets', 'celebration-beverage', 'chocolate-gift-box'],
            ],
        ];
    }
}
