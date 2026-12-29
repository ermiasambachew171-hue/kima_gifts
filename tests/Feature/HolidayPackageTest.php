<?php

namespace Tests\Feature;

use App\Filament\Resources\SurprisePackageResource\Pages\ManageSurprisePackages;
use App\Models\ArtistService;
use App\Models\Product;
use App\Models\SurprisePackage;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class HolidayPackageTest extends TestCase
{
    use RefreshDatabase;

    private Product $sheep;

    private Product $cake;

    private int $cakeSizeId;

    private int $twoKilogramsId;

    private int $occasionId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('catalog_artist_manager');
        $this->actingAs($user);

        $this->sheep = $this->fixtureProduct(['name' => 'Holiday Sheep', 'slug' => 'holiday-sheep']);
        $this->cake = $this->fixtureProduct(['name' => 'Holiday Cake', 'slug' => 'holiday-cake']);
        $cakeSize = $this->cake->attributes()->create(['name' => 'Cake Size', 'is_required' => true]);
        $cakeSize->options()->create(['label' => '1 KG', 'extra_price_etb' => 0, 'extra_price_usd' => 0]);
        $twoKilograms = $cakeSize->options()->create(['label' => '2 KG', 'extra_price_etb' => 850, 'extra_price_usd' => 15]);
        $this->cakeSizeId = $cakeSize->id;
        $this->twoKilogramsId = $twoKilograms->id;
        $this->occasionId = $this->fixtureOccasion(['name' => 'Gena', 'slug' => 'gena'])->id;
    }

    public function test_catalog_manager_can_create_and_edit_exact_gift_bundle_presets(): void
    {
        $data = [
            'name' => 'Admin Gena Bundle', 'slug' => 'admin-gena-bundle',
            'package_type' => 'gift_bundle', 'occasions' => [$this->occasionId],
            'tagline' => 'Admin curated', 'description' => 'Admin curated holiday gifts.',
            'price_etb' => 1100, 'price_usd' => 20,
            'delivery_fee_etb' => 175, 'delivery_fee_usd' => 4,
            'is_popular' => false, 'is_active' => true,
            'items' => [
                ['product_id' => $this->sheep->id, 'quantity' => 2, 'selected_options' => []],
                ['product_id' => $this->cake->id, 'quantity' => 1, 'selected_options' => [$this->cakeSizeId => $this->twoKilogramsId]],
            ],
            'name_am' => 'የአስተዳዳሪ የገና ጥቅል', 'tagline_am' => 'በአስተዳዳሪ የተመረጠ',
            'description_am' => 'በአስተዳዳሪ የተመረጡ የበዓል ስጦታዎች።',
        ];

        Livewire::test(ManageSurprisePackages::class)
            ->callAction('create', data: $data)
            ->assertHasNoActionErrors();

        $bundle = SurprisePackage::query()->where('slug', 'admin-gena-bundle')->sole();
        $this->assertSame('gift_bundle', $bundle->package_type);
        $this->assertNull($bundle->tier_level);
        $this->assertFalse($bundle->requiresArtist());
        $this->assertEquals(175, $bundle->delivery_fee_etb);
        $this->assertEquals(4, $bundle->delivery_fee_usd);
        $this->assertSame(2, $bundle->items()->count());
        $this->assertSame([$this->occasionId], $bundle->occasions()->pluck('occasions.id')->all());
        $cakePreset = $bundle->items()->where('product_id', $this->cake->id)->sole();
        $this->assertSame([$this->cakeSizeId => $this->twoKilogramsId], $cakePreset->selected_options);

        $data['price_etb'] = 1250;
        $data['delivery_fee_etb'] = 225;
        $data['delivery_fee_usd'] = 5;
        $data['items'][0]['quantity'] = 3;
        Livewire::test(ManageSurprisePackages::class)
            ->callTableAction('edit', $bundle, data: $data)
            ->assertHasNoTableActionErrors();

        $this->assertEquals(1250, $bundle->fresh()->price_etb);
        $this->assertEquals(225, $bundle->fresh()->delivery_fee_etb);
        $this->assertEquals(5, $bundle->fresh()->delivery_fee_usd);
        $this->assertSame(3, $bundle->items()->where('product_id', $this->sheep->id)->sole()->quantity);
        $this->assertSame(2, $bundle->items()->count());
        $this->assertSame('gift_bundle', $bundle->fresh()->package_type);
    }

    public function test_catalog_manager_can_create_an_independent_artist_tier_without_gift_items(): void
    {
        $defaultService = ArtistService::create([
            'name' => 'Personal Greeting', 'slug' => 'personal-greeting', 'is_active' => true,
        ]);

        Livewire::test(ManageSurprisePackages::class)
            ->callAction('create', data: [
                'name' => 'Admin VIP Tier', 'slug' => 'admin-vip-tier',
                'package_type' => 'service_tier', 'tier_level' => 'vip',
                'default_artist_service_id' => $defaultService->id,
                'tagline' => 'Artist supported', 'description' => 'An independent VIP service tier.',
                'price_etb' => 2500, 'price_usd' => 45,
                'delivery_fee_etb' => 300, 'delivery_fee_usd' => 6,
                'occasion_services' => ['Luxury gift packaging', 'Photo and video capture'],
                'occasion_services_am' => ['Luxury gift packaging' => 'የቅንጦት ማሸጊያ'],
                'is_popular' => true, 'is_active' => true,
                'items' => [],
            ])->assertHasNoActionErrors();

        $tier = SurprisePackage::query()->where('slug', 'admin-vip-tier')->sole();
        $this->assertSame('service_tier', $tier->package_type);
        $this->assertSame('vip', $tier->tier_level);
        $this->assertTrue($tier->requiresArtist());
        $this->assertSame($defaultService->id, $tier->default_artist_service_id);
        $this->assertEquals(300, $tier->delivery_fee_etb);
        $this->assertEquals(6, $tier->delivery_fee_usd);
        $this->assertSame(0, $tier->items()->count());
        $this->assertSame(0, $tier->occasions()->count());
        $this->assertSame(['Luxury gift packaging', 'Photo and video capture'], $tier->occasion_services);
    }

    public function test_artist_tier_requires_an_active_default_service(): void
    {
        $inactive = ArtistService::create([
            'name' => 'Inactive Default', 'slug' => 'inactive-default', 'is_active' => false,
        ]);
        $data = [
            'name' => 'Invalid VIP Tier', 'slug' => 'invalid-vip-tier',
            'package_type' => 'service_tier', 'tier_level' => 'vip',
            'tagline' => 'Artist supported', 'description' => 'An independent VIP service tier.',
            'price_etb' => 2500, 'price_usd' => 45,
            'delivery_fee_etb' => 300, 'delivery_fee_usd' => 6,
            'occasion_services' => ['Luxury gift packaging'],
            'is_popular' => false, 'is_active' => true,
        ];

        Livewire::test(ManageSurprisePackages::class)
            ->callAction('create', data: $data)
            ->assertHasActionErrors(['default_artist_service_id']);
        Livewire::test(ManageSurprisePackages::class)
            ->callAction('create', data: $data + ['default_artist_service_id' => $inactive->id])
            ->assertHasActionErrors(['default_artist_service_id']);
        $this->assertDatabaseMissing('surprise_packages', ['slug' => 'invalid-vip-tier']);
    }
}
