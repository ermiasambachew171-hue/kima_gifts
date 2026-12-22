<?php

namespace Tests\Feature;

use App\Filament\Resources\OccasionResource\Pages\ManageOccasions;
use App\Models\Artist;
use App\Models\Category;
use App\Models\Occasion;
use App\Models\PackageAddon;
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

    private SurprisePackage $standard;

    private SurprisePackage $vip;

    private PackageAddon $weddingAddon;

    private PackageAddon $holidayAddon;

    private Artist $weddingArtist;

    private Artist $holidayArtist;

    private Occasion $wedding;

    private Occasion $holiday;

    protected function setUp(): void
    {
        parent::setUp();

        $category = Category::create(['name' => 'Gifts', 'slug' => 'gifts', 'is_active' => true]);
        $this->weddingProduct = $this->createProduct($category, 'Wedding Roses', 'wedding-roses', 1000);
        $this->holidayProduct = $this->createProduct($category, 'Holiday Chocolates', 'holiday-chocolates', 800);
        $inactiveProduct = $this->createProduct($category, 'Inactive Gift', 'inactive-gift', 500);
        $inactiveProduct->update(['is_active' => false]);

        $this->standard = $this->createPackage('Standard Surprise', 'standard-surprise', 'standard', 500, false);
        $this->vip = $this->createPackage('VIP Surprise', 'vip-surprise', 'vip', 2500, true);
        $this->weddingAddon = $this->createAddon('Wedding Card', 150);
        $this->holidayAddon = $this->createAddon('Holiday Chocolates', 200);
        $this->weddingArtist = $this->createArtist('Wedding Artist', 'wedding-artist', 3500);
        $this->holidayArtist = $this->createArtist('Holiday Artist', 'holiday-artist', 2800);

        $this->wedding = Occasion::create([
            'name' => 'Wedding', 'slug' => 'wedding', 'description' => 'Wedding collection.',
            'sort_order' => 1, 'is_featured' => true, 'is_active' => true,
        ]);
        $this->wedding->products()->attach([$this->weddingProduct->id, $inactiveProduct->id]);
        $this->wedding->packages()->attach([$this->standard->id, $this->vip->id]);
        $this->wedding->addons()->attach($this->weddingAddon->id);
        $this->wedding->artists()->attach($this->weddingArtist->id);

        $this->holiday = Occasion::create([
            'name' => 'Holiday', 'slug' => 'holiday', 'description' => 'Holiday collection.',
            'sort_order' => 2, 'is_featured' => true, 'is_active' => true,
        ]);
        $this->holiday->products()->attach($this->holidayProduct->id);
        $this->holiday->packages()->attach($this->vip->id);
        $this->holiday->addons()->attach($this->holidayAddon->id);
        $this->holiday->artists()->attach($this->holidayArtist->id);

        $inactive = Occasion::create([
            'name' => 'Inactive', 'slug' => 'inactive', 'description' => 'Hidden collection.',
            'is_featured' => true, 'is_active' => false,
        ]);
        $inactive->products()->attach($this->holidayProduct->id);
    }

    public function test_homepage_and_occasion_page_expose_only_active_curated_records(): void
    {
        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Home')
            ->has('occasions', 2)
            ->where('occasions.0.slug', 'wedding')
            ->where('occasions.0.packageCount', 2)
            ->where('occasions.1.slug', 'holiday'));

        $this->get('/occasions/wedding')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('OccasionDetail')
            ->where('occasion.slug', 'wedding')
            ->where('occasion.productIds', [$this->weddingProduct->id])
            ->where('occasion.packageIds', [$this->standard->id, $this->vip->id])
            ->where('occasion.addonIds', [$this->weddingAddon->id])
            ->where('occasion.artistIds', [$this->weddingArtist->id])
            ->has('products', 2)
            ->has('packages', 2)
            ->has('addons', 2)
            ->has('artists', 2));

        $this->get('/occasions/inactive')->assertNotFound();
        $this->get('/occasions/missing')->assertNotFound();
    }

    public function test_surprise_packages_page_exposes_active_products_and_their_filter_and_option_data(): void
    {
        $attribute = $this->weddingProduct->attributes()->create(['name' => 'Packaging', 'is_required' => true]);
        $attribute->options()->create(['label' => 'Luxury Gold', 'extra_price_etb' => 150, 'extra_price_usd' => 3]);

        $this->get('/surprise-packages')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('SurprisePackages')
            ->has('products', 2)
            ->where('products.0.slug', 'holiday-chocolates')
            ->where('products.0.categorySlug', 'gifts')
            ->where('products.1.slug', 'wedding-roses')
            ->where('products.1.category', 'Gifts')
            ->where('products.1.categorySlug', 'gifts')
            ->where('products.1.attributes.0.name', 'Packaging')
            ->where('products.1.attributes.0.options.0.label', 'Luxury Gold')
            ->has('packages', 2));
    }

    public function test_quote_enforces_occasion_package_addon_and_artist_membership(): void
    {
        $this->postJson('/api/v1/cart/calculate', $this->quotePayload([
            'occasion_slug' => 'missing',
            'items' => [['product_id' => $this->weddingProduct->id, 'quantity' => 1, 'options' => []]],
        ]))->assertUnprocessable()->assertJsonValidationErrors('occasion_slug');

        $this->postJson('/api/v1/cart/calculate', $this->quotePayload([
            'occasion_slug' => 'holiday', 'package_slug' => $this->standard->slug,
        ]))->assertUnprocessable()->assertJsonValidationErrors('package_slug');

        $this->postJson('/api/v1/cart/calculate', $this->quotePayload([
            'occasion_slug' => 'holiday', 'package_slug' => $this->vip->slug,
            'addon_ids' => [$this->weddingAddon->id],
            'artist_id' => $this->holidayArtist->id,
            'artist_service' => 'Live Song',
        ]))->assertUnprocessable()->assertJsonValidationErrors('addon_ids');

        $this->postJson('/api/v1/cart/calculate', $this->quotePayload([
            'occasion_slug' => 'holiday', 'package_slug' => $this->vip->slug,
            'artist_id' => $this->weddingArtist->id,
            'artist_service' => 'Live Song',
        ]))->assertUnprocessable()->assertJsonValidationErrors('artist_id');

        $this->postJson('/api/v1/cart/calculate', $this->quotePayload([
            'occasion_slug' => 'wedding', 'package_slug' => $this->standard->slug,
            'addon_ids' => [$this->weddingAddon->id],
        ]))->assertOk()->assertJson([
            'package_fee' => 500, 'addons_fee' => 150, 'delivery_fee' => 100, 'total' => 750,
        ]);

        $this->postJson('/api/v1/cart/calculate', $this->quotePayload([
            'occasion_slug' => 'holiday', 'package_slug' => $this->vip->slug,
            'addon_ids' => [$this->holidayAddon->id],
            'artist_id' => $this->holidayArtist->id,
            'artist_service' => 'Live Song',
        ]))->assertOk()->assertJson([
            'package_fee' => 2500, 'artist_fee' => 2800, 'addons_fee' => 200, 'total' => 5600,
        ]);
    }

    public function test_checkout_rejects_out_of_collection_services_before_creating_an_order(): void
    {
        $this->postJson('/api/v1/checkout/chapa/initialize', [
            'checkout_key' => '123e4567-e89b-42d3-a456-426614174000',
            'buyer_mode' => 'local', 'currency' => 'ETB',
            'buyer' => ['name' => 'Buyer', 'email' => 'buyer@example.com', 'phone' => '+251911000000', 'country' => 'Ethiopia', 'city' => 'Addis Ababa'],
            'recipient' => ['name' => 'Recipient', 'phone' => '+251922000000', 'save' => false],
            'delivery' => ['city' => 'Addis Ababa', 'sub_city' => 'Bole', 'address' => 'Test Address', 'date' => now()->addDay()->toDateString(), 'time_window' => '10:00 - 12:00'],
            'items' => [], 'package_slug' => $this->standard->slug, 'occasion_slug' => 'holiday',
            'addon_ids' => [], 'artist_id' => null,
        ])->assertUnprocessable()->assertJsonValidationErrors('package_slug');

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_gift_only_lines_remain_globally_purchasable_in_an_occasion_context(): void
    {
        // Occasion collections curate discovery; they do not remove the unified
        // gift-only purchasing flow or prevent a shared bag across collections.
        $this->postJson('/api/v1/cart/calculate', $this->quotePayload([
            'occasion_slug' => 'wedding',
            'items' => [['product_id' => $this->holidayProduct->id, 'quantity' => 1, 'options' => []]],
        ]))->assertOk()->assertJson(['subtotal' => 800, 'delivery_fee' => 100, 'total' => 900]);
    }

    public function test_catalog_manager_can_create_an_occasion_with_curated_relationships(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('catalog_artist_manager');
        $this->actingAs($user);

        Livewire::test(ManageOccasions::class)
            ->callAction('create', data: [
                'name' => 'Graduation', 'slug' => 'graduation',
                'description' => 'A curated graduation collection.', 'image_path' => null,
                'sort_order' => 3, 'is_featured' => true, 'is_active' => true,
                'products' => [$this->holidayProduct->id],
                'packages' => [$this->standard->id],
                'addons' => [$this->holidayAddon->id],
                'artists' => [$this->holidayArtist->id],
            ])->assertHasNoActionErrors();

        $occasion = Occasion::query()->where('slug', 'graduation')->sole();
        $this->assertSame([$this->holidayProduct->id], $occasion->products->modelKeys());
        $this->assertSame([$this->standard->id], $occasion->packages->modelKeys());
        $this->assertSame([$this->holidayAddon->id], $occasion->addons->modelKeys());
        $this->assertSame([$this->holidayArtist->id], $occasion->artists->modelKeys());
    }

    /** @return array<string, mixed> */
    private function quotePayload(array $overrides): array
    {
        return array_merge([
            'currency' => 'ETB', 'items' => [], 'package_slug' => null, 'occasion_slug' => null,
            'addon_ids' => [], 'artist_id' => null, 'artist_service' => null,
            'delivery' => ['date' => now()->addDays(2)->toDateString()],
        ], $overrides);
    }

    private function createProduct(Category $category, string $name, string $slug, float $price): Product
    {
        return Product::create([
            'category_id' => $category->id, 'name' => $name, 'slug' => $slug, 'sku' => strtoupper($slug),
            'short_description' => $name, 'description' => $name,
            'price_etb' => $price, 'price_usd' => 20, 'stock_quantity' => 10, 'is_active' => true,
            'gallery' => ['/images/red-rose-bouquet.jpg'],
        ]);
    }

    private function createPackage(string $name, string $slug, string $tier, float $price, bool $requiresArtist): SurprisePackage
    {
        return SurprisePackage::create([
            'name' => $name, 'slug' => $slug, 'tier_level' => $tier, 'tagline' => $name,
            'description' => $name, 'price_etb' => $price, 'price_usd' => 45,
            'included_services' => ['Coordination'], 'requires_artist' => $requiresArtist, 'is_active' => true,
        ]);
    }

    private function createAddon(string $name, float $price): PackageAddon
    {
        return PackageAddon::create([
            'name' => $name, 'description' => $name, 'price_etb' => $price, 'price_usd' => 4,
            'applicable_tiers' => ['standard', 'vip', 'vvip'], 'is_active' => true,
        ]);
    }

    private function createArtist(string $name, string $slug, float $fee): Artist
    {
        return Artist::create([
            'name' => $name, 'slug' => $slug, 'role_type' => 'musician', 'bio' => $name,
            'available_services' => ['Live Song'], 'participation_fee_etb' => $fee,
            'participation_fee_usd' => 63, 'is_available' => true,
        ]);
    }
}
