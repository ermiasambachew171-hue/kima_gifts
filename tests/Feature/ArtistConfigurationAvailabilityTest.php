<?php

namespace Tests\Feature;

use App\Enums\ArtistBookingStatus;
use App\Enums\OrderStatus;
use App\Filament\Resources\ArtistResource\Pages\EditArtist;
use App\Filament\Resources\ArtistResource\RelationManagers\ConfigurationUnavailabilitiesRelationManager;
use App\Models\Artist;
use App\Models\ArtistService;
use App\Models\ArtistConfigurationUnavailability;
use App\Models\Occasion;
use App\Models\Product;
use App\Models\SurprisePackage;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ArtistConfigurationAvailabilityTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    private SurprisePackage $bundle;

    private SurprisePackage $otherBundle;

    private SurprisePackage $vip;

    private SurprisePackage $vvip;

    private Artist $artist;

    private Artist $otherArtist;

    private Occasion $occasion;

    private ArtistService $liveService;

    private ArtistService $greetingService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->product = $this->fixtureProduct(['name' => 'Included Gift', 'slug' => 'included-gift']);
        $this->artist = $this->fixtureArtist([
            'name' => 'Assigned Artist', 'slug' => 'assigned-artist',
            'available_services' => ['Live Song', 'Personal Greeting'],
        ]);
        $this->otherArtist = $this->fixtureArtist(['name' => 'Other Artist', 'slug' => 'other-artist']);
        $this->liveService = $this->artist->serviceOffers()->with('service')->whereHas('service', fn ($query) => $query->where('name', 'Live Song'))->sole()->service;
        $this->greetingService = $this->artist->serviceOffers()->with('service')->whereHas('service', fn ($query) => $query->where('name', 'Personal Greeting'))->sole()->service;
        $this->bundle = $this->bundle('gena-bundle', 'Gena Bundle');
        $this->otherBundle = $this->bundle('birthday-bundle', 'Birthday Bundle');
        $this->vip = $this->fixturePackage('service_tier', 'vip', ['slug' => 'vip-surprise']);
        $this->vvip = $this->fixturePackage('service_tier', 'vvip', ['slug' => 'vvip-surprise']);
        $this->occasion = $this->fixtureOccasion(
            ['name' => 'Gena', 'slug' => 'gena'],
            [$this->product->id],
            [$this->bundle->id, $this->otherBundle->id],
            [$this->artist->id, $this->otherArtist->id],
        );
    }

    public function test_calendar_and_checkout_scope_exact_rules_to_bundle_tier_and_service(): void
    {
        $date = $this->date(5);
        $this->artist->configurationUnavailabilities()->create([
            'unavailable_date' => $date,
            'surprise_package_id' => $this->bundle->id,
            'service_package_id' => $this->vip->id,
            'artist_service_id' => $this->liveService->id,
            'reason' => 'Only this exact configuration is blocked.',
        ]);

        $response = $this->calendar($this->payload())->assertOk()
            ->assertJsonPath('artist_id', $this->artist->id)
            ->assertJsonPath('artist_available', true)
            ->assertJsonPath('configuration.surprise_package_id', $this->bundle->id)
            ->assertJsonPath('configuration.service_package_id', $this->vip->id)
            ->assertJsonPath('configuration.artist_service_id', $this->liveService->id);
        $this->assertSame([$date], $response->json('unavailable_dates'));

        foreach ([
            'another bundle' => $this->payload(['package_slug' => $this->otherBundle->slug]),
            'another tier' => $this->payload(['service_package_slug' => $this->vvip->slug]),
            'another service' => $this->payload([
                'artist_service_id' => $this->greetingService->id,
                'artist_service' => $this->greetingService->name,
            ]),
        ] as $label => $payload) {
            $dates = $this->calendar($payload)->assertOk()->json('unavailable_dates');
            $this->assertNotContains($date, $dates, "The exact rule leaked to {$label}.");
        }

        $this->postJson('/api/v1/cart/calculate', $this->payload(['delivery' => ['date' => $date]]))
            ->assertUnprocessable()->assertJsonValidationErrors('delivery.date');
        $this->postJson('/api/v1/cart/calculate', $this->payload([
            'package_slug' => $this->otherBundle->slug,
            'delivery' => ['date' => $date],
        ]))->assertOk();
    }

    public function test_calendar_combines_global_exact_and_active_booking_dates_only(): void
    {
        $globalDate = $this->date(2);
        $exactDate = $this->date(3);
        $bookedDate = $this->date(4);
        $cancelledDate = $this->date(5);
        $this->artist->unavailabilities()->create(['unavailable_date' => $globalDate]);
        $this->artist->configurationUnavailabilities()->create([
            'unavailable_date' => $exactDate,
            'surprise_package_id' => $this->bundle->id,
            'service_package_id' => $this->vip->id,
            'artist_service_id' => $this->liveService->id,
        ]);
        $this->fixtureOrder([
            'occasion_id' => $this->occasion->id,
            'surprise_package_id' => $this->bundle->id,
            'service_package_id' => $this->vip->id,
            'artist_id' => $this->artist->id,
            'artist_service_id' => $this->liveService->id,
            'artist_service' => $this->liveService->name,
            'artist_booking_status' => ArtistBookingStatus::Pending,
            'status' => OrderStatus::OrderReceived,
            'delivery_date' => $bookedDate,
        ]);
        $this->fixtureOrder([
            'occasion_id' => $this->occasion->id,
            'surprise_package_id' => $this->bundle->id,
            'service_package_id' => $this->vip->id,
            'artist_id' => $this->artist->id,
            'artist_service_id' => $this->liveService->id,
            'artist_service' => $this->liveService->name,
            'artist_booking_status' => ArtistBookingStatus::Pending,
            'status' => OrderStatus::Cancelled,
            'delivery_date' => $cancelledDate,
        ]);

        $dates = $this->calendar($this->payload())->assertOk()->json('unavailable_dates');
        $this->assertEqualsCanonicalizing([$globalDate, $exactDate, $bookedDate], $dates);
        $this->assertNotContains($cancelledDate, $dates);

        $configuration = [
            'surprise_package_id' => $this->otherBundle->id,
            'service_package_id' => $this->vip->id,
            'artist_service_id' => $this->liveService->id,
        ];
        $this->assertFalse($this->artist->isAvailableOn($bookedDate, $configuration));
        $this->assertTrue($this->artist->isAvailableOn($cancelledDate, $configuration));
    }

    public function test_calendar_rejects_incomplete_or_mismatched_configuration_instead_of_using_date_only_availability(): void
    {
        $this->calendar($this->payload(['artist_id' => $this->otherArtist->id]))
            ->assertUnprocessable()->assertJsonValidationErrors('artist_id');
        $this->calendar($this->payload(['package_slug' => 'missing-bundle']))
            ->assertUnprocessable()->assertJsonValidationErrors('package_slug');
        $this->postJson("/api/v1/artists/{$this->artist->id}/availability/configuration", [
            'from' => $this->date(1),
            'delivery' => ['date' => $this->date(2)],
        ])->assertUnprocessable()->assertJsonValidationErrors(['currency', 'package_slug', 'service_package_slug']);
    }

    public function test_catalog_manager_can_create_edit_and_delete_an_exact_unavailability_rule_in_filament(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $manager = User::factory()->create(['is_active' => true]);
        $manager->assignRole('catalog_artist_manager');
        $this->actingAs($manager);
        $date = $this->date(7);
        $this->assertTrue($manager->can('create', ArtistConfigurationUnavailability::class));
        $this->assertTrue($manager->can('update', $this->artist));
        $data = [
            'unavailable_date' => $date,
            'surprise_package_id' => $this->bundle->id,
            'service_package_id' => $this->vip->id,
            'artist_service_id' => $this->liveService->id,
            'reason' => 'Rehearsal for this production only.',
        ];

        Livewire::test(ConfigurationUnavailabilitiesRelationManager::class, [
            'ownerRecord' => $this->artist,
            'pageClass' => EditArtist::class,
        ])->callTableAction('create', data: $data)->assertHasNoTableActionErrors();

        $rule = $this->artist->configurationUnavailabilities()->sole();
        $this->assertSame($date, $rule->unavailable_date->toDateString());
        $this->assertSame($this->bundle->id, $rule->surprise_package_id);
        $this->assertSame($this->vip->id, $rule->service_package_id);
        $this->assertSame($this->liveService->id, $rule->artist_service_id);
        $this->assertSame('Rehearsal for this production only.', $rule->reason);

        $data['reason'] = 'Updated rehearsal note.';
        Livewire::test(ConfigurationUnavailabilitiesRelationManager::class, [
            'ownerRecord' => $this->artist,
            'pageClass' => EditArtist::class,
        ])->callTableAction('edit', $rule, data: $data)->assertHasNoTableActionErrors();
        $this->assertSame('Updated rehearsal note.', $rule->fresh()->reason);
        $this->assertSame(1, $this->artist->configurationUnavailabilities()->count());

        Livewire::test(ConfigurationUnavailabilitiesRelationManager::class, [
            'ownerRecord' => $this->artist,
            'pageClass' => EditArtist::class,
        ])->callTableAction('delete', $rule)->assertHasNoTableActionErrors();
        $this->assertSame(0, $this->artist->configurationUnavailabilities()->count());
    }

    public function test_catalog_manager_rejects_unoffered_and_duplicate_exact_rules(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $manager = User::factory()->create(['is_active' => true]);
        $manager->assignRole('catalog_artist_manager');
        $this->actingAs($manager);
        $data = [
            'unavailable_date' => $this->date(8),
            'surprise_package_id' => $this->bundle->id,
            'service_package_id' => $this->vip->id,
            'artist_service_id' => $this->greetingService->id,
            'reason' => 'Invalid until the artist offers this service.',
        ];

        Livewire::test(ConfigurationUnavailabilitiesRelationManager::class, [
            'ownerRecord' => $this->otherArtist,
            'pageClass' => EditArtist::class,
        ])->callTableAction('create', data: $data)
            ->assertHasTableActionErrors(['artist_service_id']);
        $this->assertSame(0, ArtistConfigurationUnavailability::query()->count());

        $data['artist_service_id'] = $this->liveService->id;
        Livewire::test(ConfigurationUnavailabilitiesRelationManager::class, [
            'ownerRecord' => $this->artist,
            'pageClass' => EditArtist::class,
        ])->callTableAction('create', data: $data)
            ->assertHasNoTableActionErrors();
        Livewire::test(ConfigurationUnavailabilitiesRelationManager::class, [
            'ownerRecord' => $this->artist,
            'pageClass' => EditArtist::class,
        ])->callTableAction('create', data: $data)
            ->assertHasTableActionErrors(['unavailable_date']);

        $this->assertSame(1, ArtistConfigurationUnavailability::query()->count());
    }

    public function test_filament_rejects_inactive_and_wrong_type_exact_rule_references(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $manager = User::factory()->create(['is_active' => true]);
        $manager->assignRole('catalog_artist_manager');
        $this->actingAs($manager);
        $inactiveBundle = $this->fixturePackage('gift_bundle', null, ['is_active' => false]);
        $inactiveTier = $this->vvip;
        $inactiveTier->update(['is_active' => false]);
        $valid = [
            'unavailable_date' => $this->date(9),
            'surprise_package_id' => $this->bundle->id,
            'service_package_id' => $this->vip->id,
            'artist_service_id' => $this->liveService->id,
        ];
        $cases = [
            'inactive bundle' => ['surprise_package_id', $inactiveBundle->id],
            'wrong-type bundle' => ['surprise_package_id', $this->vip->id],
            'inactive tier' => ['service_package_id', $inactiveTier->id],
            'wrong-type tier' => ['service_package_id', $this->bundle->id],
        ];

        foreach ($cases as [$field, $value]) {
            Livewire::test(ConfigurationUnavailabilitiesRelationManager::class, [
                'ownerRecord' => $this->artist,
                'pageClass' => EditArtist::class,
            ])->callTableAction('create', data: array_merge($valid, [$field => $value]))
                ->assertHasTableActionErrors([$field]);
        }

        $this->liveService->update(['is_active' => false]);
        Livewire::test(ConfigurationUnavailabilitiesRelationManager::class, [
            'ownerRecord' => $this->artist,
            'pageClass' => EditArtist::class,
        ])->callTableAction('create', data: $valid)
            ->assertHasTableActionErrors(['artist_service_id']);
        $this->liveService->update(['is_active' => true]);
        $this->artist->serviceOffers()->where('artist_service_id', $this->liveService->id)
            ->update(['is_active' => false]);
        Livewire::test(ConfigurationUnavailabilitiesRelationManager::class, [
            'ownerRecord' => $this->artist,
            'pageClass' => EditArtist::class,
        ])->callTableAction('create', data: $valid)
            ->assertHasTableActionErrors(['artist_service_id']);

        $this->assertSame(0, ArtistConfigurationUnavailability::query()->count());
    }

    /** @return array<string, mixed> */
    private function payload(array $overrides = []): array
    {
        return array_replace_recursive([
            'currency' => 'ETB',
            'items' => [],
            'checkout_mode' => 'occasion_bundle',
            'package_slug' => $this->bundle->slug,
            'service_package_slug' => $this->vip->slug,
            'occasion_slug' => $this->occasion->slug,
            'artist_id' => $this->artist->id,
            'artist_service_id' => $this->liveService->id,
            'artist_service' => $this->liveService->name,
            'delivery' => ['date' => $this->date(10)],
            'from' => $this->date(1),
        ], $overrides);
    }

    private function calendar(array $payload)
    {
        return $this->postJson("/api/v1/artists/{$this->artist->id}/availability/configuration", $payload);
    }

    private function bundle(string $slug, string $name): SurprisePackage
    {
        $bundle = $this->fixturePackage('gift_bundle', null, ['slug' => $slug, 'name' => $name]);
        $bundle->items()->create(['product_id' => $this->product->id, 'quantity' => 1, 'selected_options' => []]);

        return $bundle;
    }

    private function date(int $days): string
    {
        return now()->addDays($days)->toDateString();
    }
}
