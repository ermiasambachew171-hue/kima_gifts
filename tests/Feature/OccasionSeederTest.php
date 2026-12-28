<?php

namespace Tests\Feature;

use App\Models\Occasion;
use App\Models\SurprisePackage;
use App\Services\OrderPricing;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\OccasionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OccasionSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_general_occasion_has_a_complete_quoteable_starter_bundle_and_reseeding_preserves_admin_edits(): void
    {
        $this->seed(CatalogSeeder::class);
        $this->seed(OccasionSeeder::class);

        $expectations = [
            'wedding' => ['wedding-elegance-bundle', 1200, ['red-rose-bouquet', 'leather-handbag']],
            'holiday' => ['holiday-sharing-bundle', 600, ['chocolate-gift-box', 'cuddly-teddy-bear']],
            'birthday' => ['birthday-celebration-bundle', 800, ['celebration-birthday-cake', 'cuddly-teddy-bear']],
            'anniversary' => ['anniversary-romance-bundle', 1000, ['red-rose-gift-box', 'luxury-perfume-set']],
        ];

        $this->assertSame(4, SurprisePackage::query()->giftBundles()->count());
        foreach ($expectations as $occasionSlug => [$bundleSlug, $bundleFee, $productSlugs]) {
            $occasion = Occasion::query()->where('slug', $occasionSlug)->firstOrFail();
            $this->assertSame(1, $occasion->packages()->count(), "Missing starter bundle for {$occasionSlug}");
            $bundle = $occasion->packages()->firstOrFail();
            $this->assertSame($bundleSlug, $bundle->slug);
            $this->assertSame('gift_bundle', $bundle->package_type);
            $this->assertNull($bundle->tier_level);
            $this->assertEqualsCanonicalizing($productSlugs, $bundle->items()->with('product')->get()->pluck('product.slug')->all());

            $quote = app(OrderPricing::class)->quote([
                'checkout_mode' => 'occasion_bundle',
                'occasion_slug' => $occasionSlug,
                'package_slug' => $bundleSlug,
                'service_package_slug' => 'standard-surprise',
                'currency' => 'ETB',
                'items' => [],
                'artist_id' => null,
                'artist_service' => null,
                'delivery' => ['date' => now()->addWeek()->toDateString()],
            ]);

            $this->assertCount(2, $quote['items']);
            $this->assertEquals($bundleFee, $quote['package_fee']);
            $this->assertEquals(500, $quote['service_fee']);
            $this->assertEquals(0, $quote['artist_fee']);
            $this->assertEquals(100, $quote['delivery_fee']);
            $this->assertEquals(
                round($quote['subtotal'] + $quote['package_fee'] + $quote['service_fee'] + $quote['delivery_fee'], 2),
                $quote['total'],
            );
            foreach ($quote['items'] as $item) {
                foreach ($item['product']->attributes as $attribute) {
                    if ($attribute->is_required) {
                        $this->assertArrayHasKey($attribute->id, $item['options'], "Incomplete preset options for {$occasionSlug}");
                        $this->assertNotNull($attribute->options->firstWhere('id', $item['options'][$attribute->id]));
                    }
                }
            }
        }

        $wedding = Occasion::query()->where('slug', 'wedding')->firstOrFail();
        $bundle = $wedding->packages()->firstOrFail();
        $bundle->update(['price_etb' => 777]);
        $preset = $bundle->items()->orderBy('id')->firstOrFail();
        $preset->update(['quantity' => 4]);
        $wedding->packages()->sync([]);

        $this->seed(OccasionSeeder::class);

        $this->assertEquals(777, $bundle->fresh()->price_etb);
        $this->assertSame(4, $preset->fresh()->quantity);
        $this->assertSame(0, $wedding->packages()->count());
        $this->assertSame(4, SurprisePackage::query()->giftBundles()->count());
    }
}
