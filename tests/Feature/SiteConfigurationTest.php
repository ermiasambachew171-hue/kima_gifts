<?php

namespace Tests\Feature;

use App\Filament\Pages\SiteConfiguration as SiteConfigurationPage;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\SiteConfiguration;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class SiteConfigurationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_super_admin_can_open_the_single_page_and_save_every_configuration_tab(): void
    {
        $this->actingAs($this->administrator());

        $this->get('/admin/site-configuration')
            ->assertOk()
            ->assertSee('Site Configuration');

        Livewire::test(SiteConfigurationPage::class)
            ->assertSee('Brand & admin')
            ->assertSee('Contact & social')
            ->assertSee('Homepage hero')
            ->assertSee('Add social account')
            ->assertSee('Add hero slide')
            ->fillForm($this->validData())
            ->call('save')
            ->assertHasNoFormErrors();

        $record = SiteConfiguration::current();
        $this->assertSame(1, SiteConfiguration::query()->count());
        $this->assertSame('Kima Custom', $record->app_title);
        $this->assertSame('Kima Custom Operations', $record->admin_title);
        $this->assertSame('care@example.com', $record->contact_email);
        $this->assertCount(1, $record->social_links);
        $this->assertCount(1, $record->hero_slides);

        $shared = $record->fresh()->toFrontend();
        $this->assertSame('Kima Custom', $shared['appTitle']);
        $this->assertSame('https://instagram.com/kimacustom', $shared['socialLinks'][0]['url']);
        $this->assertSame('/images/hero-surprise.jpg', $shared['heroSlides'][0]['image']);
        $this->assertSame('Shop the collection', $shared['heroSlides'][0]['buttonText']);
        $this->assertSame('/gifts', $shared['heroSlides'][0]['buttonLink']);

        $request = Request::create('/');
        $request->setLaravelSession(app('session')->driver());
        $props = app(HandleInertiaRequests::class)->share($request);
        $this->assertSame('Kima Custom', $props['siteConfiguration']['appTitle']);
        $this->assertSame('Kima Custom', $props['appName']);

        $this->get('/admin')->assertOk()->assertSee('Kima Custom Operations');
    }

    public function test_unsafe_social_and_hero_links_are_rejected_without_saving(): void
    {
        $this->actingAs($this->administrator());
        $data = $this->validData();
        $data['social_links'][0]['url'] = 'javascript:alert(1)';
        $data['hero_slides'][0]['button_link'] = 'javascript:alert(1)';

        Livewire::test(SiteConfigurationPage::class)
            ->fillForm($data)
            ->call('save')
            ->assertHasFormErrors();

        $this->assertSame('Kima Gifts', SiteConfiguration::current()->app_title);
    }

    public function test_empty_and_omitted_repeaters_remain_distinct(): void
    {
        $this->actingAs($this->administrator());
        $record = SiteConfiguration::current();
        $record->update([
            'social_links' => [['platform' => 'instagram', 'url' => 'https://instagram.com/kimagifts', 'is_active' => true]],
            'hero_slides' => [['title' => 'Existing slide', 'image_url' => '/images/hero-surprise.jpg', 'is_active' => true]],
        ]);
        $this->assertCount(1, $record->fresh()->toFrontend()['heroSlides']);

        Livewire::test(SiteConfigurationPage::class)
            ->fillForm(['social_links' => [], 'hero_slides' => []])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame([], $record->fresh()->social_links);
        $this->assertSame([], $record->fresh()->hero_slides);
        $this->assertSame([], $record->fresh()->toFrontend()['socialLinks']);
        $this->assertSame([], $record->fresh()->toFrontend()['heroSlides']);

        Livewire::test(SiteConfigurationPage::class)
            ->set('data', ['app_title' => 'Renamed Kima'])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame([], $record->fresh()->social_links);
        $this->assertSame([], $record->fresh()->hero_slides);
        $this->assertSame('Renamed Kima', $record->fresh()->app_title);
    }

    public function test_hero_image_upload_is_stored_on_the_public_disk(): void
    {
        Storage::fake('public');
        $this->actingAs($this->administrator());
        $data = $this->validData();
        $data['hero_slides'][0]['image'] = [UploadedFile::fake()->image('hero.jpg', 1200, 630)];
        $data['hero_slides'][0]['image_url'] = null;

        Livewire::test(SiteConfigurationPage::class)
            ->fillForm($data)
            ->call('save')
            ->assertHasNoFormErrors();

        $path = SiteConfiguration::current()->hero_slides[0]['image'];
        $this->assertIsString($path);
        $this->assertStringStartsWith('site/hero/', $path);
        Storage::disk('public')->assertExists($path);
        $this->assertStringContainsString('/storage/site/hero/', SiteConfiguration::current()->toFrontend()['heroSlides'][0]['image']);
    }

    public function test_non_image_hero_upload_is_rejected_without_saving(): void
    {
        Storage::fake('public');
        $this->actingAs($this->administrator());
        $data = $this->validData();
        $data['hero_slides'][0]['image'] = [UploadedFile::fake()->create('payload.php', 10, 'application/x-php')];
        $data['hero_slides'][0]['image_url'] = null;

        Livewire::test(SiteConfigurationPage::class)
            ->fillForm($data)
            ->assertHasFormErrors();

        $this->assertSame([], SiteConfiguration::current()->fresh()->hero_slides);
    }

    public function test_defaults_are_available_before_the_table_exists(): void
    {
        Schema::shouldReceive('hasTable')->once()->with('site_configurations')->andReturn(false);

        $shared = SiteConfiguration::shared();
        $this->assertSame('Kima Gifts', $shared['appTitle']);
        $this->assertSame([], $shared['heroSlides']);
        $this->assertCount(3, $shared['socialLinks']);
    }

    public function test_blank_contacts_and_empty_lists_stay_blank_when_reopening_the_form(): void
    {
        $record = SiteConfiguration::current();
        $record->update([
            'contact_email' => null,
            'contact_phone' => null,
            'contact_address' => null,
            'working_hours' => null,
            'social_links' => [],
            'hero_slides' => [],
        ]);
        $record->refresh();
        $shared = $record->toFrontend();
        $this->assertSame(['address' => '', 'email' => '', 'phone' => '', 'workingHours' => ''], $shared['contact']);
        $this->assertSame([], $shared['socialLinks']);
        $this->assertSame([], $shared['heroSlides']);
        $this->assertNull($record->formData()['contact_email']);
        $this->assertNull($record->formData()['contact_phone']);
        $this->assertSame([], $record->formData()['social_links']);
        $this->assertSame([], $record->formData()['hero_slides']);
    }

    public function test_an_admin_with_the_explicit_permission_can_open_site_configuration(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('operations_manager');
        $user->givePermissionTo('manage_site_configuration');
        $this->actingAs($user);

        $this->get('/admin/site-configuration')->assertOk()->assertSee('Site Configuration');
        Livewire::test(SiteConfigurationPage::class)->assertSee('Save configuration');
    }

    public function test_finance_auditor_cannot_open_or_update_site_configuration(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('finance_auditor');
        $this->actingAs($user);

        $this->get('/admin/site-configuration')->assertForbidden();
        Livewire::test(SiteConfigurationPage::class)->assertForbidden();
    }

    private function administrator(): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('super_admin');

        return $user;
    }

    /** @return array<string, mixed> */
    private function validData(): array
    {
        return [
            'app_title' => 'Kima Custom',
            'app_slogan' => 'A custom thoughtful slogan',
            'app_subtitle' => 'Custom gifts',
            'app_icon_path' => null,
            'admin_title' => 'Kima Custom Operations',
            'contact_address' => "Bole Road\nAddis Ababa",
            'contact_email' => 'care@example.com',
            'contact_phone' => '+251 911 111 222',
            'working_hours' => 'Mon–Fri, 09:00–17:00 EAT',
            'social_links' => [[
                'platform' => 'instagram',
                'url' => 'https://instagram.com/kimacustom',
                'is_active' => true,
            ]],
            'hero_slides' => [[
                'image' => null,
                'image_url' => '/images/hero-surprise.jpg',
                'title' => 'A custom hero title',
                'description' => 'A custom hero description.',
                'button_text' => 'Shop the collection',
                'button_link' => '/gifts',
                'secondary_button_text' => 'Plan a surprise',
                'secondary_button_link' => '/#occasions',
                'sort_order' => 0,
                'is_active' => true,
            ]],
        ];
    }
}
