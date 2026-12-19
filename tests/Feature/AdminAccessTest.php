<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports;
use App\Filament\Widgets\ArtistPerformanceTable;
use App\Filament\Widgets\OrderProfitabilityTable;
use App\Filament\Widgets\RevenueByCategoryChart;
use App\Filament\Widgets\RevenueByCountryChart;
use App\Filament\Widgets\RevenueByPackageChart;
use App\Filament\Widgets\RevenueTrendChart;
use App\Filament\Widgets\StatsOverview;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_guests_cannot_open_admin_pages(): void
    {
        $this->get('/admin/login')->assertOk();
        $this->get('/admin')->assertRedirect(route('filament.admin.auth.login'));
        $this->get('/admin/orders')->assertRedirect(route('filament.admin.auth.login'));
        $this->get('/admin/reports')->assertRedirect(route('filament.admin.auth.login'));
    }

    public function test_panel_access_requires_an_active_user_with_an_admin_role(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $this->actingAs($user)->get('/admin')->assertForbidden();

        $inactiveAdmin = User::factory()->create(['is_active' => false]);
        $inactiveAdmin->assignRole('super_admin');
        $this->actingAs($inactiveAdmin)->get('/admin')->assertForbidden();
    }

    public function test_finance_auditor_is_limited_to_orders_and_financial_reports(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('finance_auditor');

        $this->actingAs($user)->get('/admin/orders')->assertOk();
        $this->actingAs($user)->get('/admin/reports')->assertOk();
        $this->actingAs($user)->get('/admin/products')->assertForbidden();
        $this->actingAs($user)->get('/admin/occasions')->assertForbidden();
        $this->actingAs($user)->get('/admin/shield/roles')->assertForbidden();
    }

    public function test_catalog_manager_cannot_open_orders_or_financial_reports(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('catalog_artist_manager');

        $this->actingAs($user)->get('/admin/products')->assertOk();
        $this->actingAs($user)->get('/admin/occasions')->assertOk();
        $this->actingAs($user)->get('/admin/artists')->assertOk();
        $this->actingAs($user)->get('/admin/orders')->assertForbidden();
        $this->actingAs($user)->get('/admin/reports')->assertForbidden();
    }

    public function test_operations_manager_can_manage_operations_but_not_catalog_or_roles(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('operations_manager');

        $this->actingAs($user)->get('/admin/orders')->assertOk();
        $this->actingAs($user)->get('/admin/testimonial-showcases')->assertOk();
        $this->actingAs($user)->get('/admin/reports')->assertOk();
        $this->actingAs($user)->get('/admin/products')->assertForbidden();
        $this->actingAs($user)->get('/admin/shield/roles')->assertForbidden();
    }

    public function test_financial_page_and_widgets_require_the_dedicated_financial_permission(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $role = Role::create(['name' => 'operational_reports_only', 'guard_name' => 'web']);
        $role->givePermissionTo('view_reports');
        $user->assignRole($role);
        $this->actingAs($user);

        $widgets = [
            StatsOverview::class, RevenueTrendChart::class, RevenueByCategoryChart::class,
            RevenueByPackageChart::class, RevenueByCountryChart::class,
            ArtistPerformanceTable::class, OrderProfitabilityTable::class,
        ];

        $this->assertFalse(Reports::canAccess());
        foreach ($widgets as $widget) {
            $this->assertFalse($widget::canView(), "{$widget} ignored view_financial_reports.");
        }

        $user->assignRole('finance_auditor');
        $this->assertTrue(Reports::canAccess());
        foreach ($widgets as $widget) {
            $this->assertTrue($widget::canView(), "{$widget} rejected an authorized finance auditor.");
        }
    }

    public function test_super_admin_can_manage_shield_roles(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('super_admin');

        $this->actingAs($user)->get('/admin/shield/roles')->assertOk();
    }
}
