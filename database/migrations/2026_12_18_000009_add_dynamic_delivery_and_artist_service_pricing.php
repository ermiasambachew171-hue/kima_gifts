<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('artist_services', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('slug')->unique();
            $table->string('name_am')->nullable();
            $table->unsignedInteger('sort_order')->default(0)->index();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('artist_service_offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('artist_id')->constrained()->cascadeOnDelete();
            $table->foreignId('artist_service_id')->constrained()->restrictOnDelete();
            $table->decimal('price_etb', 12, 2)->default(0);
            $table->decimal('price_usd', 10, 2)->default(0);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->unique(['artist_id', 'artist_service_id'], 'artist_service_offer_unique');
        });

        $sqlite = DB::connection()->getDriverName() === 'sqlite';
        Schema::table('surprise_packages', function (Blueprint $table) use ($sqlite): void {
            // SQLite rebuilds a parent table when a foreign key is added, which
            // fails when legacy orders already reference it inside the migration
            // transaction. Keep the portable integer reference there; offer
            // tables and all other drivers retain database-level constraints.
            if ($sqlite) {
                $table->unsignedBigInteger('default_artist_service_id')->nullable()->after('tier_level');
            } else {
                $table->foreignId('default_artist_service_id')->nullable()->after('tier_level')
                    ->constrained('artist_services')->restrictOnDelete();
            }
            $table->decimal('delivery_fee_etb', 12, 2)->default(0)->after('price_usd');
            $table->decimal('delivery_fee_usd', 10, 2)->default(0)->after('delivery_fee_etb');
        });

        Schema::table('orders', function (Blueprint $table) use ($sqlite): void {
            if ($sqlite) {
                $table->unsignedBigInteger('artist_service_id')->nullable()->after('artist_service');
            } else {
                $table->foreignId('artist_service_id')->nullable()->after('artist_service')
                    ->constrained('artist_services')->nullOnDelete();
            }
            $table->string('artist_service_reference')->nullable()->after('artist_service_id');
            $table->decimal('bundle_delivery_fee', 12, 2)->default(0)->after('delivery_fee');
            $table->decimal('service_delivery_fee', 12, 2)->default(0)->after('bundle_delivery_fee');
        });

        $now = now();
        $legacyDeliveryEtb = (float) config('kima.delivery_fee.ETB', 100);
        $legacyDeliveryUsd = (float) config('kima.delivery_fee.USD', 2);

        // Preserve existing checkout totals. Administrators can subsequently
        // move or split delivery between each bundle and service tier.
        DB::table('surprise_packages')->where('package_type', 'gift_bundle')->update([
            'delivery_fee_etb' => $legacyDeliveryEtb,
            'delivery_fee_usd' => $legacyDeliveryUsd,
            'updated_at' => $now,
        ]);
        DB::table('surprise_packages')->where('package_type', 'service_tier')->update([
            'delivery_fee_etb' => 0,
            'delivery_fee_usd' => 0,
            'updated_at' => $now,
        ]);
        DB::table('orders')->update([
            'bundle_delivery_fee' => DB::raw('delivery_fee'),
            'service_delivery_fee' => 0,
        ]);

        $serviceIds = [];
        $canonicalNames = [];
        $usedSlugs = [];
        $artists = DB::table('artists')->get([
            'id', 'available_services', 'available_services_am',
            'participation_fee_etb', 'participation_fee_usd',
        ]);

        foreach ($artists as $artist) {
            $names = json_decode((string) $artist->available_services, true);
            if (! is_array($names)) {
                continue;
            }
            $translations = json_decode((string) $artist->available_services_am, true);
            $translations = is_array($translations) ? $translations : [];
            $offered = [];

            foreach (array_values($names) as $index => $value) {
                if (! is_string($value) || trim($value) === '') {
                    continue;
                }
                $name = trim($value);
                $key = Str::lower($name);
                if (isset($offered[$key])) {
                    continue;
                }
                $offered[$key] = true;

                if (! isset($serviceIds[$key])) {
                    $baseSlug = Str::slug($name) ?: 'artist-service-'.substr(hash('sha256', $key), 0, 12);
                    $slug = $baseSlug;
                    $suffix = 2;
                    while (isset($usedSlugs[Str::lower($slug)])) {
                        $slug = $baseSlug.'-'.$suffix++;
                    }
                    $usedSlugs[Str::lower($slug)] = true;
                    $translation = $translations[$name] ?? null;
                    $serviceIds[$key] = DB::table('artist_services')->insertGetId([
                        'name' => $name,
                        'slug' => $slug,
                        'name_am' => is_string($translation) && trim($translation) !== '' ? trim($translation) : null,
                        'sort_order' => count($serviceIds),
                        'is_active' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    $canonicalNames[$key] = $name;
                }

                DB::table('artist_service_offers')->insert([
                    'artist_id' => $artist->id,
                    'artist_service_id' => $serviceIds[$key],
                    // Each existing service inherits the old shared fee once;
                    // subsequent admin edits are fully independent per service.
                    'price_etb' => (float) $artist->participation_fee_etb,
                    'price_usd' => (float) $artist->participation_fee_usd,
                    'sort_order' => $index,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        $firstServiceId = reset($serviceIds) ?: null;
        $preferredDefaults = [
            'vip' => 'personal greeting & gift handover',
            'vvip' => 'live song performance',
        ];
        $tiers = DB::table('surprise_packages')
            ->where('package_type', 'service_tier')
            ->whereIn('tier_level', ['vip', 'vvip'])
            ->get(['id', 'tier_level']);
        foreach ($tiers as $tier) {
            $preferred = $preferredDefaults[$tier->tier_level] ?? '';
            DB::table('surprise_packages')->where('id', $tier->id)->update([
                'default_artist_service_id' => $serviceIds[$preferred] ?? $firstServiceId,
                'updated_at' => $now,
            ]);
        }

        $serviceReferences = DB::table('artist_services')->pluck('slug', 'id')->all();
        DB::table('orders')->whereNotNull('artist_service')
            ->orderBy('id')
            ->chunk(100, function ($orders) use ($serviceIds, $serviceReferences, $now): void {
                foreach ($orders as $order) {
                    $key = Str::lower(trim((string) $order->artist_service));
                    $serviceId = $serviceIds[$key] ?? null;
                    DB::table('orders')->where('id', $order->id)->update([
                        'artist_service_id' => $serviceId,
                        'artist_service_reference' => $serviceId ? ($serviceReferences[$serviceId] ?? null) : null,
                        'updated_at' => $now,
                    ]);
                }
            });
    }

    public function down(): void
    {
        $sqlite = DB::connection()->getDriverName() === 'sqlite';
        Schema::table('orders', function (Blueprint $table) use ($sqlite): void {
            if (! $sqlite) {
                $table->dropForeign(['artist_service_id']);
            }
            $table->dropColumn(['artist_service_id', 'artist_service_reference', 'bundle_delivery_fee', 'service_delivery_fee']);
        });
        Schema::table('surprise_packages', function (Blueprint $table) use ($sqlite): void {
            if (! $sqlite) {
                $table->dropForeign(['default_artist_service_id']);
            }
            $table->dropColumn(['default_artist_service_id', 'delivery_fee_etb', 'delivery_fee_usd']);
        });
        Schema::dropIfExists('artist_service_offers');
        Schema::dropIfExists('artist_services');
    }
};
