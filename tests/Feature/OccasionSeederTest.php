<?php

namespace Tests\Feature;

use App\Models\Occasion;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\OccasionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OccasionSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_starter_wedding_and_holiday_collections_are_distinct_and_idempotent(): void
    {
        $this->seed(CatalogSeeder::class);
        $this->seed(OccasionSeeder::class);

        $wedding = Occasion::query()->where('slug', 'wedding')->sole();
        $holiday = Occasion::query()->where('slug', 'holiday')->sole();
        $this->assertNotSame($wedding->products->modelKeys(), $holiday->products->modelKeys());
        $this->assertNotSame($wedding->packages->modelKeys(), $holiday->packages->modelKeys());
        $this->assertNotSame($wedding->artists->modelKeys(), $holiday->artists->modelKeys());
        $this->assertSame(['vip-surprise', 'vvip-surprise'], $wedding->packages->pluck('slug')->all());
        $this->assertSame(['standard-surprise', 'vip-surprise'], $holiday->packages->pluck('slug')->all());

        $counts = [$wedding->products()->count(), $wedding->packages()->count(), $holiday->products()->count()];
        $this->seed(OccasionSeeder::class);
        $this->assertSame($counts, [$wedding->products()->count(), $wedding->packages()->count(), $holiday->products()->count()]);
        $this->assertSame(4, Occasion::query()->count());
    }
}
