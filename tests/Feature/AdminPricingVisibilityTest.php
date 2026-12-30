<?php

namespace Tests\Feature;

use App\Filament\Resources\ArtistResource\Pages\CreateArtist;
use App\Filament\Resources\ArtistResource\Pages\EditArtist;
use App\Filament\Resources\SurprisePackageResource\Pages\ManageSurprisePackages;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminPricingVisibilityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    #[DataProvider('authorizedRoles')]
    public function test_authorized_roles_can_find_and_render_dynamic_pricing_controls(string $role): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);
        $this->actingAs($user);
        $artist = $this->fixtureArtist();

        $this->get('/admin')->assertOk()
            ->assertSee('Artist Services')
            ->assertSee('Surprise Packages');
        $this->get('/admin/artist-services')->assertOk();
        $this->get('/admin/surprise-packages')->assertOk();
        $this->get("/admin/artists/{$artist->getRouteKey()}/edit")->assertOk()
            ->assertSee('Individually priced services')
            ->assertSee('Price (ETB)');

        Livewire::test(CreateArtist::class)
            ->assertSee('Individually priced services')
            ->assertSee('Price (ETB)')
            ->assertSee('Price (USD)');
        Livewire::test(EditArtist::class, ['record' => $artist->getRouteKey()])
            ->assertSee('Individually priced services')
            ->assertSee('Price (ETB)')
            ->assertSee('Price (USD)');

        foreach (['vip', 'vvip'] as $level) {
            $tier = $this->fixturePackage('service_tier', $level);

            Livewire::test(ManageSurprisePackages::class)
                ->mountTableAction('edit', $tier)
                ->assertMountedActionModalSee('Default artist service')
                ->assertMountedActionModalSee('Delivery and equipment')
                ->assertMountedActionModalSee('Delivery / equipment (ETB)')
                ->assertMountedActionModalSee('Delivery / equipment (USD)');
        }

        Livewire::test(ManageSurprisePackages::class)
            ->mountAction('create')
            ->assertMountedActionModalSee('Delivery and equipment')
            ->assertMountedActionModalDontSee('Default artist service')
            ->fillForm(['package_type' => 'service_tier', 'tier_level' => 'vip'])
            ->assertMountedActionModalSee('Default artist service')
            ->assertMountedActionModalSee('Delivery / equipment (USD)');
    }

    /** @return array<string, array{string}> */
    public static function authorizedRoles(): array
    {
        return [
            'super admin' => ['super_admin'],
            'catalog and artist manager' => ['catalog_artist_manager'],
        ];
    }

    #[DataProvider('unauthorizedRoles')]
    public function test_roles_without_catalog_permissions_cannot_see_or_open_pricing_resources(string $role): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);
        $this->actingAs($user);
        $artist = $this->fixtureArtist();

        $this->get('/admin')->assertOk()
            ->assertDontSee('Artist Services')
            ->assertDontSee('Surprise Packages');

        foreach ([
            '/admin/artists',
            '/admin/artists/create',
            "/admin/artists/{$artist->getRouteKey()}/edit",
            '/admin/artist-services',
            '/admin/surprise-packages',
        ] as $url) {
            $this->get($url)->assertForbidden();
        }
    }

    /** @return array<string, array{string}> */
    public static function unauthorizedRoles(): array
    {
        return [
            'operations manager' => ['operations_manager'],
            'finance auditor' => ['finance_auditor'],
        ];
    }
}
