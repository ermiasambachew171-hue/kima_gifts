<?php

namespace Tests\Feature;

use App\Models\Artist;
use App\Models\ArtistServiceOffer;
use App\Models\Occasion;
use App\Models\Product;
use App\Models\ProductAttributeOption;
use App\Models\SurprisePackage;
use App\Support\StorefrontData;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\HolidayPackageSeeder;
use Database\Seeders\OccasionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HolidayPackageSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_basic_gold_and_platinum_presets_are_complete_and_idempotent(): void
    {
        $this->seedStarterCatalog();

        $expectations = [
            'gena-basic-bundle' => [500, 9, 3],
            'gena-gold-bundle' => [1000, 18, 5],
            'gena-platinum-bundle' => [2000, 36, 7],
            'eid-al-fitr-basic-bundle' => [500, 9, 3],
            'eid-al-fitr-gold-bundle' => [1200, 22, 6],
            'eid-al-fitr-platinum-bundle' => [2000, 36, 7],
        ];
        foreach ($expectations as $slug => [$etb, $usd, $itemCount]) {
            $package = SurprisePackage::query()->where('slug', $slug)->sole();
            $this->assertEquals($etb, $package->price_etb);
            $this->assertEquals($usd, $package->price_usd);
            $this->assertSame($itemCount, $package->items()->count());
            $this->assertNull($package->tier_level);
            $this->assertSame('gift_bundle', $package->package_type);
            $this->assertNotEmpty($package->name_am);
            $this->assertNotEmpty($package->tagline_am);
            $this->assertNotEmpty($package->description_am);
        }

        $genaOccasion = Occasion::query()->where('slug', 'gena')->sole();
        $eidOccasion = Occasion::query()->where('slug', 'eid-al-fitr')->sole();
        $this->assertEqualsCanonicalizing(
            ['gena-basic-bundle', 'gena-gold-bundle', 'gena-platinum-bundle'],
            $genaOccasion->packages()->pluck('slug')->all(),
        );
        $this->assertEqualsCanonicalizing(
            ['eid-al-fitr-basic-bundle', 'eid-al-fitr-gold-bundle', 'eid-al-fitr-platinum-bundle'],
            $eidOccasion->packages()->pluck('slug')->all(),
        );
        foreach ([$genaOccasion, $eidOccasion] as $occasion) {
            $summary = StorefrontData::occasion($occasion->fresh()->load('packages'));
            $this->assertSame(3, $summary['packageCount']);
            $this->assertSame(500.0, $summary['startingPriceEtb']);
            $this->assertSame(9.0, $summary['startingPriceUsd']);
            $this->assertSame(2, $occasion->fresh()->holiday_package_seed_version);
        }

        $this->assertEqualsCanonicalizing(
            ['holiday-sheep', 'holiday-hen', 'farm-eggs-30', 'cooking-oil-5-litres', 'holiday-celebration-cake', 'assorted-holiday-sweets', 'celebration-beverage', 'chocolate-gift-box', 'celebration-birthday-cake'],
            $genaOccasion->products()->pluck('slug')->all(),
        );
        $this->assertEqualsCanonicalizing(
            ['holiday-hen', 'farm-eggs-30', 'cooking-oil-5-litres', 'holiday-celebration-cake', 'assorted-holiday-sweets', 'celebration-beverage', 'chocolate-gift-box'],
            $eidOccasion->products()->pluck('slug')->all(),
        );
        $activeArtistIds = Artist::available()->pluck('id')->all();
        $this->assertEqualsCanonicalizing($activeArtistIds, $genaOccasion->artists()->pluck('artists.id')->all());
        $this->assertEqualsCanonicalizing($activeArtistIds, $eidOccasion->artists()->pluck('artists.id')->all());
        $this->assertDatabaseHas('occasions', ['slug' => 'gena', 'video_path' => '/media/kima-hero.mp4']);
        $this->assertDatabaseHas('occasions', ['slug' => 'eid-al-fitr', 'video_path' => '/media/kima-hero.mp4']);
        $this->assertDatabaseMissing('occasions', ['slug' => 'eid-al-adha']);
        $this->assertDatabaseMissing('surprise_packages', ['slug' => 'gena-christmas-package']);
        $this->assertDatabaseMissing('surprise_packages', ['slug' => 'eid-al-fitr-family-package']);

        $this->assertCakeSize('gena-gold-bundle', '1 KG');
        $this->assertCakeSize('gena-platinum-bundle', '2 KG');
        $this->assertCakeSize('eid-al-fitr-basic-bundle', '1 KG');
        $this->assertCakeSize('eid-al-fitr-gold-bundle', '2 KG');
        $this->assertCakeSize('eid-al-fitr-platinum-bundle', '2 KG');
        $this->assertTrue(SurprisePackage::query()->where('slug', 'eid-al-fitr-platinum-bundle')->sole()
            ->items()->whereHas('product', fn ($query) => $query->where('slug', 'chocolate-gift-box'))->exists());

        $standard = SurprisePackage::query()->where('slug', 'standard-surprise')->sole();
        $this->assertSame('service_tier', $standard->package_type);
        $this->assertSame(['Delivery person only', 'Premium gift packaging', 'Handwritten letter', 'Delivery photo proof'], $standard->occasion_services);

        // Later runs must not overwrite prices, preset contents, or any
        // relationship choices an administrator made after the starter seed.
        $gena = SurprisePackage::query()->where('slug', 'gena-gold-bundle')->sole();
        $gena->update(['price_etb' => 777]);
        $gena->items()->orderBy('id')->first()->update(['quantity' => 4]);
        $genaOccasion->update(['name' => 'Admin Gena']);
        $sheep = Product::query()->where('slug', 'holiday-sheep')->sole();
        $sheep->update(['price_etb' => 123]);
        $genaOccasion->products()->sync([$sheep->id]);
        $genaOccasion->packages()->sync([]);
        $genaOccasion->artists()->sync([]);

        $this->seed(HolidayPackageSeeder::class);

        $this->assertEquals(777, $gena->fresh()->price_etb);
        $this->assertSame(4, $gena->items()->orderBy('id')->first()->fresh()->quantity);
        $this->assertSame('Admin Gena', $genaOccasion->fresh()->name);
        $this->assertEquals(123, $sheep->fresh()->price_etb);
        $this->assertSame([$sheep->id], $genaOccasion->products()->pluck('products.id')->all());
        $this->assertSame(0, $genaOccasion->packages()->count());
        $this->assertSame(0, $genaOccasion->artists()->count());
        foreach ($expectations as $slug => [$etb, $usd, $itemCount]) {
            $this->assertSame($itemCount, SurprisePackage::query()->where('slug', $slug)->sole()->items()->count());
        }
    }

    public function test_pristine_legacy_assignment_upgrades_once_without_resetting_other_admin_choices(): void
    {
        $this->seedStarterCatalog();
        $occasion = Occasion::query()->where('slug', 'gena')->sole();
        $legacy = $this->createLegacyPackage('gena-christmas-package', 'Gena / Christmas Family Bundle', 1000);
        $sheep = Product::query()->where('slug', 'holiday-sheep')->sole();
        $legacy->items()->create(['product_id' => $sheep->id, 'quantity' => 1, 'selected_options' => []]);

        $occasion->packages()->sync([$legacy->id]);
        $occasion->products()->sync([$sheep->id]);
        $occasion->artists()->sync([]);
        $occasion->forceFill(['holiday_package_seed_version' => 0])->save();

        $this->seed(HolidayPackageSeeder::class);

        $this->assertEqualsCanonicalizing(
            ['gena-basic-bundle', 'gena-gold-bundle', 'gena-platinum-bundle'],
            $occasion->packages()->pluck('slug')->all(),
        );
        $this->assertSame([$sheep->id], $occasion->products()->pluck('products.id')->all());
        $this->assertSame(0, $occasion->artists()->count());
        $this->assertSame(2, $occasion->fresh()->holiday_package_seed_version);
        $this->assertSame('Gena / Christmas Family Bundle', $legacy->fresh()->name);
        $this->assertSame(1, $legacy->items()->count());

        $legacy->update(['name' => 'Admin legacy name']);
        $this->seed(HolidayPackageSeeder::class);
        $this->assertSame('Admin legacy name', $legacy->fresh()->name);
        $this->assertSame(3, $occasion->packages()->count());
    }

    public function test_customized_legacy_assignment_is_left_for_admin_review(): void
    {
        $this->seedStarterCatalog();
        $occasion = Occasion::query()->where('slug', 'gena')->sole();
        $legacy = $this->createLegacyPackage('gena-christmas-package', 'Admin Legacy Bundle', 777);
        $custom = SurprisePackage::query()->where('slug', 'gena-basic-bundle')->sole();
        $custom->update(['price_etb' => 888]);
        $occasion->packages()->sync([$legacy->id, $custom->id]);
        $occasion->forceFill(['holiday_package_seed_version' => 0])->save();
        $assignedIds = [$legacy->id, $custom->id];

        $this->seed(HolidayPackageSeeder::class);

        $this->assertEqualsCanonicalizing($assignedIds, $occasion->packages()->pluck('surprise_packages.id')->all());
        $this->assertEquals(777, $legacy->fresh()->price_etb);
        $this->assertSame('Admin Legacy Bundle', $legacy->fresh()->name);
        $this->assertEquals(888, $custom->fresh()->price_etb);
        $this->assertSame(2, $occasion->fresh()->holiday_package_seed_version);

        $occasion->packages()->sync([]);
        $this->seed(HolidayPackageSeeder::class);
        $this->assertSame(0, $occasion->packages()->count());
    }

    public function test_reseeding_does_not_restore_an_administrator_deleted_offer(): void
    {
        $this->seed([RolePermissionSeeder::class, CatalogSeeder::class]);
        $offer = ArtistServiceOffer::query()->firstOrFail();
        $serviceId = $offer->artist_service_id;
        $artistId = $offer->artist_id;
        $offer->delete();

        $this->seed(CatalogSeeder::class);

        $this->assertDatabaseMissing('artist_service_offers', [
            'artist_id' => $artistId,
            'artist_service_id' => $serviceId,
        ]);
        $this->assertSame(7, ArtistServiceOffer::query()->count());
    }

    public function test_reseeding_preserves_dynamic_prices_delivery_fees_and_tier_defaults(): void
    {
        $this->seedStarterCatalog();

        $this->assertDatabaseCount('artist_services', 4);
        $this->assertDatabaseCount('artist_service_offers', 8);
        foreach (Artist::query()->with('serviceOffers')->get() as $artist) {
            $this->assertNotEmpty($artist->serviceOffers);
            foreach ($artist->serviceOffers as $offer) {
                $this->assertEquals($artist->participation_fee_etb, $offer->price_etb);
                $this->assertEquals($artist->participation_fee_usd, $offer->price_usd);
            }
        }
        $standard = SurprisePackage::query()->where('slug', 'standard-surprise')->sole();
        $vip = SurprisePackage::query()->where('slug', 'vip-surprise')->sole();
        $vvip = SurprisePackage::query()->where('slug', 'vvip-surprise')->sole();
        $this->assertNull($standard->default_artist_service_id);
        $this->assertSame('Personal Greeting & Gift Handover', $vip->defaultArtistService->name);
        $this->assertSame('Live Song Performance', $vvip->defaultArtistService->name);
        $this->assertEquals(0, $standard->delivery_fee_etb);
        $this->assertEquals(0, $vip->delivery_fee_usd);
        $gena = SurprisePackage::query()->where('slug', 'gena-gold-bundle')->sole();
        $this->assertEquals(100, $gena->delivery_fee_etb);
        $this->assertEquals(2, $gena->delivery_fee_usd);

        $artist = Artist::query()->where('slug', 'teddy-afa')->sole();
        $offer = $artist->serviceOffers()->orderBy('id')->firstOrFail();
        $offer->update(['price_etb' => 4321, 'price_usd' => 43, 'is_active' => false]);
        $vip->update([
            'delivery_fee_etb' => 275, 'delivery_fee_usd' => 6,
            'default_artist_service_id' => $vvip->default_artist_service_id,
        ]);
        $gena->update(['delivery_fee_etb' => 175, 'delivery_fee_usd' => 4]);

        $this->seedStarterCatalog();

        $this->assertEquals(4321, $offer->fresh()->price_etb);
        $this->assertEquals(43, $offer->fresh()->price_usd);
        $this->assertFalse($offer->fresh()->is_active);
        $this->assertEquals(275, $vip->fresh()->delivery_fee_etb);
        $this->assertEquals(6, $vip->fresh()->delivery_fee_usd);
        $this->assertSame($vvip->default_artist_service_id, $vip->fresh()->default_artist_service_id);
        $this->assertEquals(175, $gena->fresh()->delivery_fee_etb);
        $this->assertEquals(4, $gena->fresh()->delivery_fee_usd);
        $this->assertSame(1, $artist->unavailabilities()
            ->whereDate('unavailable_date', now()->addDays(3)->toDateString())
            ->count());
    }

    private function seedStarterCatalog(): void
    {
        $this->seed(CatalogSeeder::class);
        $this->seed(OccasionSeeder::class);
        $this->seed(HolidayPackageSeeder::class);
    }

    private function assertCakeSize(string $packageSlug, string $expectedLabel): void
    {
        $package = SurprisePackage::query()->where('slug', $packageSlug)->sole();
        $cake = $package->items()->whereHas(
            'product',
            fn ($query) => $query->where('slug', 'holiday-celebration-cake'),
        )->sole();
        $this->assertCount(1, $cake->selected_options);
        $attributeId = array_key_first($cake->selected_options);
        $option = ProductAttributeOption::query()->findOrFail($cake->selected_options[$attributeId]);
        $this->assertSame($expectedLabel, $option->label);
        $this->assertSame($attributeId, $option->product_attribute_id);
        $this->assertTrue($option->attribute()->firstOrFail()->is_required);
    }

    private function createLegacyPackage(string $slug, string $name, int $price): SurprisePackage
    {
        return SurprisePackage::query()->create([
            'name' => $name,
            'slug' => $slug,
            'package_type' => 'gift_bundle',
            'tier_level' => null,
            'tagline' => 'Legacy starter bundle',
            'description' => 'Legacy starter bundle retained for upgrade verification.',
            'price_etb' => $price,
            'price_usd' => 18,
            'delivery_fee_etb' => 100,
            'delivery_fee_usd' => 2,
            'occasion_services' => null,
            'is_popular' => true,
            'is_active' => true,
        ]);
    }
}
