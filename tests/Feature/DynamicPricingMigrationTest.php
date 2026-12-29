<?php

namespace Tests\Feature;

use App\Models\ArtistService;
use App\Models\ArtistServiceOffer;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DynamicPricingMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_migration_preserves_legacy_totals_and_backfills_independent_offers_and_snapshots(): void
    {
        config()->set('kima.delivery_fee.ETB', 125);
        config()->set('kima.delivery_fee.USD', 3);

        $artist = $this->fixtureArtist([
            'name' => 'Legacy Artist', 'slug' => 'legacy-artist',
            'participation_fee_etb' => 400, 'participation_fee_usd' => 8,
            'available_services' => ['Live Song Performance', 'Personal Greeting & Gift Handover'],
            'available_services_am' => ['Live Song Performance' => 'የቀጥታ ዘፈን'],
        ]);
        $otherArtist = $this->fixtureArtist([
            'name' => 'Other Legacy Artist', 'slug' => 'other-legacy-artist',
            'participation_fee_etb' => 600, 'participation_fee_usd' => 12,
            'available_services' => ['Live Song Performance'],
        ]);
        $bundle = $this->fixturePackage('gift_bundle', null, ['slug' => 'legacy-bundle']);
        $vip = $this->fixturePackage('service_tier', 'vip', ['slug' => 'legacy-vip']);
        $vvip = $this->fixturePackage('service_tier', 'vvip', ['slug' => 'legacy-vvip']);
        $order = $this->fixtureOrder([
            'surprise_package_id' => $bundle->id,
            'service_package_id' => $vip->id,
            'artist_id' => $artist->id,
            'artist_service' => 'Live Song Performance',
            'delivery_fee' => 175,
        ]);
        $originalTotal = $order->total_amount;
        $legacyOrder = $order->getAttributes();
        unset(
            $legacyOrder['artist_service_id'], $legacyOrder['artist_service_reference'],
            $legacyOrder['bundle_delivery_fee'], $legacyOrder['service_delivery_fee'],
        );
        // SQLite cannot rebuild a referenced parent table during rollback.
        // Recreate this legacy order after rolling back instead of disabling
        // foreign-key enforcement or dropping the other legacy relationships.
        DB::table('orders')->delete();
        DB::table('occasion_surprise_package')->delete();

        $migration = require database_path('migrations/2026_12_18_000009_add_dynamic_delivery_and_artist_service_pricing.php');
        $migration->down();
        $this->assertFalse(Schema::hasTable('artist_services'));
        $this->assertFalse(Schema::hasColumn('orders', 'bundle_delivery_fee'));
        $this->assertFalse(Schema::hasColumn('surprise_packages', 'delivery_fee_etb'));

        DB::table('orders')->insert($legacyOrder);
        $migration->up();
        $order = Order::query()->findOrFail($legacyOrder['id']);

        $this->assertSame(2, ArtistService::query()->count());
        $this->assertSame(3, ArtistServiceOffer::query()->count());
        $live = ArtistService::query()->where('slug', 'live-song-performance')->sole();
        $greeting = ArtistService::query()->where('slug', 'personal-greeting-gift-handover')->sole();
        $this->assertSame('የቀጥታ ዘፈን', $live->name_am);
        $this->assertEquals(400, $artist->serviceOffers()->where('artist_service_id', $live->id)->sole()->price_etb);
        $this->assertEquals(8, $artist->serviceOffers()->where('artist_service_id', $live->id)->sole()->price_usd);
        $this->assertEquals(400, $artist->serviceOffers()->where('artist_service_id', $greeting->id)->sole()->price_etb);
        $this->assertEquals(600, $otherArtist->serviceOffers()->where('artist_service_id', $live->id)->sole()->price_etb);
        $this->assertEquals(12, $otherArtist->serviceOffers()->where('artist_service_id', $live->id)->sole()->price_usd);

        $this->assertEquals(125, $bundle->fresh()->delivery_fee_etb);
        $this->assertEquals(3, $bundle->fresh()->delivery_fee_usd);
        $this->assertEquals(0, $vip->fresh()->delivery_fee_etb);
        $this->assertEquals(0, $vvip->fresh()->delivery_fee_usd);
        $this->assertSame($greeting->id, $vip->fresh()->default_artist_service_id);
        $this->assertSame($live->id, $vvip->fresh()->default_artist_service_id);

        $order->refresh();
        $this->assertSame($live->id, $order->artist_service_id);
        $this->assertSame('live-song-performance', $order->artist_service_reference);
        $this->assertSame('Live Song Performance', $order->artist_service);
        $this->assertSame('175.00', $order->delivery_fee);
        $this->assertSame('175.00', $order->bundle_delivery_fee);
        $this->assertSame('0.00', $order->service_delivery_fee);
        $this->assertSame($originalTotal, $order->total_amount);
    }
}
