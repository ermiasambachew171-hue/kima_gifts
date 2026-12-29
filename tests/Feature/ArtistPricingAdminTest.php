<?php

namespace Tests\Feature;

use App\Filament\Resources\ArtistResource\Pages\CreateArtist;
use App\Filament\Resources\ArtistResource\Pages\EditArtist;
use App\Filament\Resources\ArtistServiceResource\Pages\ManageArtistServices;
use App\Models\Artist;
use App\Models\ArtistService;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ArtistPricingAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_catalog_manager_can_manage_services_and_guard_records_in_use(): void
    {
        $manager = $this->actingAsCatalogManager();
        $this->assertTrue($manager->can('create', ArtistService::class));

        Livewire::test(ManageArtistServices::class)
            ->callAction('create', data: [
                'name' => 'Live Song Performance', 'slug' => 'live-song-performance',
                'name_am' => 'የቀጥታ ዘፈን', 'sort_order' => 2, 'is_active' => true,
            ])->assertHasNoActionErrors();
        $service = ArtistService::query()->where('slug', 'live-song-performance')->sole();

        Livewire::test(ManageArtistServices::class)
            ->callTableAction('edit', $service, data: [
                'name' => 'Live Performance', 'slug' => 'live-performance',
                'name_am' => 'ቀጥታ ትርኢት', 'sort_order' => 1, 'is_active' => false,
            ])->assertHasNoTableActionErrors();
        $this->assertSame('Live Performance', $service->fresh()->name);
        $this->assertSame('live-performance', $service->fresh()->slug);
        $this->assertFalse($service->fresh()->is_active);

        Livewire::test(ManageArtistServices::class)
            ->callAction('create', data: [
                'name' => 'Live Performance', 'slug' => 'duplicate-canonical-name',
                'sort_order' => 3, 'is_active' => true,
            ])->assertHasActionErrors(['name']);
        $this->assertDatabaseMissing('artist_services', ['slug' => 'duplicate-canonical-name']);

        $artist = $this->fixtureArtist(['available_services' => []]);
        $artist->serviceOffers()->create([
            'artist_service_id' => $service->id,
            'price_etb' => 1000, 'price_usd' => 20, 'is_active' => true,
        ]);
        Livewire::test(ManageArtistServices::class)
            ->callTableAction('delete', $service)
            ->assertHasNoTableActionErrors();
        $this->assertDatabaseHas('artist_services', ['id' => $service->id]);

        $unused = ArtistService::create([
            'name' => 'Unused Service', 'slug' => 'unused-service', 'is_active' => true,
        ]);
        Livewire::test(ManageArtistServices::class)
            ->callTableAction('delete', $unused)
            ->assertHasNoTableActionErrors();
        $this->assertDatabaseMissing('artist_services', ['id' => $unused->id]);
    }

    public function test_catalog_manager_can_create_and_edit_independent_artist_offer_prices(): void
    {
        $this->actingAsCatalogManager();
        $live = ArtistService::create([
            'name' => 'Live Song', 'slug' => 'live-song', 'is_active' => true,
        ]);
        $greeting = ArtistService::create([
            'name' => 'Personal Greeting', 'slug' => 'personal-greeting', 'is_active' => true,
        ]);

        Livewire::test(CreateArtist::class)
            ->fillForm([
                'name' => 'Admin Artist', 'slug' => 'admin-artist', 'stage_name' => 'Admin',
                'role_type' => 'musician', 'bio' => 'An administrator-created artist.',
                'serviceOffers' => [
                    ['artist_service_id' => $live->id, 'price_etb' => 1100, 'price_usd' => 22, 'sort_order' => 0, 'is_active' => true],
                    ['artist_service_id' => $greeting->id, 'price_etb' => 700, 'price_usd' => 14, 'sort_order' => 1, 'is_active' => true],
                ],
                'is_available' => true, 'is_featured' => false,
            ])->call('create')->assertHasNoFormErrors();

        $artist = Artist::query()->where('slug', 'admin-artist')->sole();
        $this->assertSame([], $artist->available_services);
        $this->assertSame(2, $artist->serviceOffers()->count());
        $this->assertEquals(1100, $artist->serviceOffers()->where('artist_service_id', $live->id)->sole()->price_etb);
        $this->assertEquals(700, $artist->serviceOffers()->where('artist_service_id', $greeting->id)->sole()->price_etb);
        $this->assertEquals(14, $artist->serviceOffers()->where('artist_service_id', $greeting->id)->sole()->price_usd);

        Livewire::test(EditArtist::class, ['record' => $artist->getRouteKey()])
            ->fillForm([
                'serviceOffers' => [
                    ['artist_service_id' => $live->id, 'price_etb' => 1350, 'price_usd' => 27, 'sort_order' => 0, 'is_active' => true],
                ],
            ])->call('save')->assertHasNoFormErrors();

        $this->assertSame(1, $artist->serviceOffers()->count());
        $offer = $artist->serviceOffers()->sole();
        $this->assertSame($live->id, $offer->artist_service_id);
        $this->assertEquals(1350, $offer->price_etb);
        $this->assertEquals(27, $offer->price_usd);
    }

    public function test_operations_manager_cannot_manage_artist_services_or_offer_prices(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('operations_manager');
        $this->actingAs($user);
        $service = ArtistService::create([
            'name' => 'Protected Service', 'slug' => 'protected-service', 'is_active' => true,
        ]);

        $this->assertFalse($user->can('create', ArtistService::class));
        $this->assertFalse($user->can('update', $service));
        $this->assertFalse($user->can('create', Artist::class));
        Livewire::test(ManageArtistServices::class)->assertForbidden();
        Livewire::test(CreateArtist::class)->assertForbidden();
    }

    private function actingAsCatalogManager(): User
    {
        $manager = User::factory()->create(['is_active' => true]);
        $manager->assignRole('catalog_artist_manager');
        $this->actingAs($manager);

        return $manager;
    }
}
