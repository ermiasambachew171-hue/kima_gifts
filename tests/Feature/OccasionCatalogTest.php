<?php

namespace Tests\Feature;

use App\Filament\Resources\OccasionResource\Pages\ManageOccasions;
use App\Models\Occasion;
use App\Models\Product;
use App\Models\SurprisePackage;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Livewire\Livewire;
use Tests\TestCase;

class OccasionCatalogTest extends TestCase
{
    use RefreshDatabase;

    private Product $weddingProduct;

    private Product $holidayProduct;

    private SurprisePackage $weddingBundle;

    private SurprisePackage $holidayBundle;

    private SurprisePackage $standard;

    private SurprisePackage $vip;

    private int $weddingArtistId;

    private int $holidayArtistId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->weddingProduct = $this->fixtureProduct(['name' => 'Wedding Roses', 'slug' => 'wedding-roses']);
        $this->holidayProduct = $this->fixtureProduct(['name' => 'Holiday Chocolates', 'slug' => 'holiday-chocolates']);
        $inactiveProduct = $this->fixtureProduct(['name' => 'Inactive Gift', 'slug' => 'inactive-gift', 'is_active' => false]);

        $this->weddingBundle = $this->bundle('Wedding Bundle', 'wedding-bundle', 1000, $this->weddingProduct);
        $this->holidayBundle = $this->bundle('Holiday Bundle', 'holiday-bundle', 1200, $this->holidayProduct);
        $inactiveBundle = $this->bundle('Inactive Bundle', 'inactive-bundle', 100, $this->weddingProduct);
        $inactiveBundle->update(['is_active' => false]);
        $this->standard = $this->fixturePackage('service_tier', 'standard', [
            'name' => 'Standard Surprise', 'slug' => 'standard-surprise', 'price_etb' => 500,
        ]);
        $this->vip = $this->fixturePackage('service_tier', 'vip', [
            'name' => 'VIP Surprise', 'slug' => 'vip-surprise', 'price_etb' => 2500,
        ]);
        $weddingArtist = $this->fixtureArtist(['name' => 'Wedding Artist', 'slug' => 'wedding-artist']);
        $holidayArtist = $this->fixtureArtist(['name' => 'Holiday Artist', 'slug' => 'holiday-artist']);
        $this->weddingArtistId = $weddingArtist->id;
        $this->holidayArtistId = $holidayArtist->id;

        $this->fixtureOccasion(
            ['name' => 'Wedding', 'slug' => 'wedding', 'sort_order' => 1],
            [$this->weddingProduct->id, $inactiveProduct->id],
            [$this->weddingBundle->id, $inactiveBundle->id],
            [$weddingArtist->id],
        );
        $this->fixtureOccasion(
            ['name' => 'Holiday', 'slug' => 'holiday', 'sort_order' => 2],
            [$this->holidayProduct->id],
            [$this->holidayBundle->id],
            [$holidayArtist->id],
        );
        $this->fixtureOccasion(['name' => 'Inactive', 'slug' => 'inactive', 'is_active' => false], [$this->holidayProduct->id]);
    }

    public function test_home_and_occasion_pages_expose_only_active_curated_records(): void
    {
        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Home')
            ->has('occasions', 2)
            ->where('occasions.0.slug', 'wedding')
            ->where('occasions.0.packageCount', 1)
            ->where('occasions.0.startingPriceEtb', 1000)
            ->where('occasions.1.slug', 'holiday')
            ->has('storefrontCatalog.products', 2)
            ->has('storefrontCatalog.packages', 4)
            ->has('storefrontCatalog.artists', 2)
            ->has('storefrontCatalog.occasions', 2));

        $this->get('/occasions/wedding')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('OccasionDetail')
            ->where('occasion.slug', 'wedding')
            ->where('occasion.productIds', [$this->weddingProduct->id])
            ->where('occasion.packageIds', [$this->weddingBundle->id])
            ->where('occasion.artistIds', [$this->weddingArtistId])
            ->has('products', 2)
            ->has('packages', 4)
            ->has('artists', 2)
            ->missing('addons'));

        $this->get('/occasions/inactive')->assertNotFound();
        $this->get('/occasions/missing')->assertNotFound();
    }

    public function test_catalog_manager_can_create_an_occasion_with_bundle_product_and_artist_assignments(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('catalog_artist_manager');
        $this->actingAs($user);

        Livewire::test(ManageOccasions::class)
            ->callAction('create', data: [
                'name' => 'Graduation', 'slug' => 'graduation',
                'description' => 'A curated graduation collection.', 'image_path' => null,
                'video_path' => null, 'video_url' => null,
                'sort_order' => 3, 'is_featured' => true, 'is_active' => true,
                'products' => [$this->holidayProduct->id],
                'packages' => [$this->holidayBundle->id],
                'artists' => [$this->holidayArtistId],
            ])->assertHasNoActionErrors();

        $occasion = Occasion::query()->where('slug', 'graduation')->sole();
        $this->assertSame([$this->holidayProduct->id], $occasion->products->modelKeys());
        $this->assertSame([$this->holidayBundle->id], $occasion->packages->modelKeys());
        $this->assertSame([$this->holidayArtistId], $occasion->artists->modelKeys());
    }

    private function bundle(string $name, string $slug, float $price, Product $product): SurprisePackage
    {
        $bundle = $this->fixturePackage('gift_bundle', null, [
            'name' => $name, 'slug' => $slug, 'price_etb' => $price,
        ]);
        $bundle->items()->create(['product_id' => $product->id, 'quantity' => 1, 'selected_options' => []]);

        return $bundle;
    }
}
