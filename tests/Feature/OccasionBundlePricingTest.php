<?php

namespace Tests\Feature;

use App\Enums\ArtistBookingStatus;
use App\Models\Artist;
use App\Models\Occasion;
use App\Models\Order;
use App\Models\Product;
use App\Models\SurprisePackage;
use App\Models\User;
use App\Services\OrderPricing;
use App\Support\StorefrontData;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class OccasionBundlePricingTest extends TestCase
{
    use RefreshDatabase;

    private Product $included;

    private Product $extra;

    private Product $outside;

    private SurprisePackage $bundle;

    private SurprisePackage $standard;

    private SurprisePackage $vip;

    private SurprisePackage $vvip;

    private Artist $artist;

    private Artist $unassignedArtist;

    private Occasion $occasion;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('services.chapa.secret_key', 'secret-key');
        config()->set('services.chapa.webhook_secret', 'webhook-secret');
        config()->set('services.chapa.base_url', 'https://api.chapa.co');
        config()->set('services.chapa.mode', 'test');
        config()->set('services.chapa.callback_url', null);
        Http::preventStrayRequests();
        $this->customer = User::factory()->create([
            'name' => 'Buyer', 'email' => 'buyer@example.com', 'is_active' => true,
        ]);
        $this->actingAs($this->customer);

        $this->included = $this->fixtureProduct([
            'name' => 'Included Sheep', 'slug' => 'included-sheep',
            'price_etb' => 5000, 'price_usd' => 100,
        ]);
        $this->extra = $this->fixtureProduct([
            'name' => 'Extra Sweets', 'slug' => 'extra-sweets',
            'price_etb' => 750, 'price_usd' => 20, 'stock_quantity' => 10,
        ]);
        $this->outside = $this->fixtureProduct([
            'name' => 'Outside Gift', 'slug' => 'outside-gift', 'price_etb' => 900,
        ]);

        $this->bundle = $this->fixturePackage('gift_bundle', null, [
            'name' => 'Gena Family Bundle', 'slug' => 'gena-family-bundle',
            'price_etb' => 1000, 'price_usd' => 18,
        ]);
        $this->bundle->items()->create([
            'product_id' => $this->included->id, 'quantity' => 1, 'selected_options' => [],
        ]);
        $this->standard = $this->fixturePackage('service_tier', 'standard', [
            'name' => 'Standard Surprise', 'slug' => 'standard-surprise',
            'price_etb' => 500, 'price_usd' => 9,
        ]);
        $this->vip = $this->fixturePackage('service_tier', 'vip', [
            'name' => 'VIP Surprise', 'slug' => 'vip-surprise',
            'price_etb' => 2500, 'price_usd' => 45,
        ]);
        $this->vvip = $this->fixturePackage('service_tier', 'vvip', [
            'name' => 'VVIP Surprise', 'slug' => 'vvip-surprise',
            'price_etb' => 7500, 'price_usd' => 135,
        ]);

        $this->artist = $this->fixtureArtist(['name' => 'Assigned Artist', 'slug' => 'assigned-artist']);
        $this->unassignedArtist = $this->fixtureArtist(['name' => 'Unassigned Artist', 'slug' => 'unassigned-artist']);
        $this->occasion = $this->fixtureOccasion(
            ['name' => 'Gena', 'slug' => 'gena'],
            [$this->included->id, $this->extra->id],
            [$this->bundle->id],
            [$this->artist->id],
        );
    }

    public function test_bundle_and_standard_tier_are_priced_independently_with_eligible_extras(): void
    {
        $response = $this->postJson('/api/v1/cart/calculate', $this->quote([
            'items' => [['product_id' => $this->extra->id, 'quantity' => 2, 'options' => []]],
        ]))->assertOk()->assertJson([
            'subtotal' => 6500,
            'package_fee' => 1000,
            'service_fee' => 500,
            'artist_fee' => 0,
            'delivery_fee' => 100,
            'total' => 8100,
            'service_package' => ['id' => $this->standard->id, 'name' => 'Standard Surprise', 'unit_price' => 500],
        ]);

        $response->assertJsonCount(2, 'items')
            ->assertJsonPath('items.0.product_id', $this->included->id)
            ->assertJsonPath('items.0.locked', true)
            ->assertJsonPath('items.1.product_id', $this->extra->id)
            ->assertJsonPath('items.1.locked', false)
            ->assertJsonPath('artist', null);

        $this->postJson('/api/v1/cart/calculate', $this->quote([
            'artist_id' => $this->artist->id, 'artist_service' => 'Live Song',
        ]))->assertUnprocessable()->assertJsonValidationErrors('artist_id');

        $this->postJson('/api/v1/cart/calculate', $this->quote([
            'artist_service' => 'Live Song',
        ]))->assertUnprocessable()->assertJsonValidationErrors('artist_id');
    }

    public function test_vip_and_vvip_require_an_assigned_available_artist_and_offered_service(): void
    {
        foreach ([$this->vip, $this->vvip] as $tier) {
            $this->postJson('/api/v1/cart/calculate', $this->quote([
                'service_package_slug' => $tier->slug,
            ]))->assertUnprocessable()->assertJsonValidationErrors('artist_id');
        }

        $this->postJson('/api/v1/cart/calculate', $this->quote([
            'service_package_slug' => $this->vip->slug,
            'artist_id' => $this->unassignedArtist->id,
            'artist_service' => 'Live Song',
        ]))->assertUnprocessable()->assertJsonValidationErrors('artist_id');

        $this->postJson('/api/v1/cart/calculate', $this->quote([
            'service_package_slug' => $this->vip->slug,
            'artist_id' => $this->artist->id,
            'artist_service' => 'Unoffered Service',
        ]))->assertUnprocessable()->assertJsonValidationErrors('artist_service');

        $this->artist->unavailabilities()->create(['unavailable_date' => now()->addDays(2)->toDateString()]);
        $this->postJson('/api/v1/cart/calculate', $this->quote([
            'service_package_slug' => $this->vip->slug,
            'artist_id' => $this->artist->id,
            'artist_service' => 'Live Song',
        ]))->assertUnprocessable()->assertJsonValidationErrors('artist_id');
        $this->artist->unavailabilities()->delete();

        $this->artist->update(['is_available' => false]);
        $this->postJson('/api/v1/cart/calculate', $this->quote([
            'service_package_slug' => $this->vip->slug,
            'artist_id' => $this->artist->id,
            'artist_service' => 'Live Song',
        ]))->assertUnprocessable()->assertJsonValidationErrors('artist_id');
        $this->artist->update(['is_available' => true]);

        $this->postJson('/api/v1/cart/calculate', $this->quote([
            'service_package_slug' => $this->vip->slug,
            'artist_id' => $this->artist->id,
            'artist_service' => 'Live Song',
        ]))->assertOk()->assertJson([
            'subtotal' => 5000, 'package_fee' => 1000, 'service_fee' => 2500,
            'artist_fee' => 3500, 'delivery_fee' => 100, 'total' => 12100,
        ]);

        $this->postJson('/api/v1/cart/calculate', $this->quote([
            'service_package_slug' => $this->vvip->slug,
            'artist_id' => $this->artist->id,
            'artist_service' => 'Live Song',
        ]))->assertOk()->assertJson(['service_fee' => 7500, 'total' => 17100]);
    }

    public function test_checkout_rejects_every_legacy_mode_mismatch_and_paid_addon_payload(): void
    {
        $otherBundle = $this->fixturePackage('gift_bundle', null, ['slug' => 'other-bundle']);
        $otherBundle->items()->create([
            'product_id' => $this->outside->id, 'quantity' => 1, 'selected_options' => [],
        ]);
        $this->fixtureOccasion(
            ['name' => 'Other', 'slug' => 'other'],
            [$this->outside->id],
            [$otherBundle->id],
        );

        $cases = [
            'gift only' => [['checkout_mode' => null, 'package_slug' => null, 'service_package_slug' => null, 'occasion_slug' => null], 'checkout_mode'],
            'package only' => [['service_package_slug' => null], 'service_package_slug'],
            'tier only' => [['package_slug' => null], 'package_slug'],
            'missing mode' => [['checkout_mode' => null], 'checkout_mode'],
            'legacy mode' => [['checkout_mode' => 'package'], 'checkout_mode'],
            'unknown occasion' => [['occasion_slug' => 'missing'], 'occasion_slug'],
            'mismatched bundle' => [['package_slug' => $otherBundle->slug], 'package_slug'],
            'tier used as bundle' => [['package_slug' => $this->standard->slug], 'package_slug'],
            'bundle used as tier' => [['service_package_slug' => $this->bundle->slug], 'service_package_slug'],
            'empty addon ids' => [['addon_ids' => []], 'addon_ids'],
            'null addons' => [['addons' => null], 'addons'],
            'zero addons fee' => [['addons_fee' => 0], 'addons_fee'],
            'package addons' => [['package_addons' => []], 'package_addons'],
            'legacy occasion id' => [['occasion_id' => null], 'occasion_id'],
            'legacy package id' => [['package_id' => null], 'package_id'],
            'legacy service tier' => [['service_tier' => null], 'service_tier'],
        ];

        foreach ($cases as $name => [$overrides, $field]) {
            $response = $this->postJson('/api/v1/checkout/chapa/initialize', $this->checkoutPayload($overrides));
            $this->assertSame(422, $response->status(), "Failed rejection case: {$name}");
            $response->assertJsonValidationErrors($field);
        }

        $this->assertDatabaseCount('orders', 0);
        Http::assertNothingSent();
    }

    public function test_included_gifts_are_server_owned_and_extras_must_belong_to_the_occasion(): void
    {
        $this->postJson('/api/v1/cart/calculate', $this->quote())
            ->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.product_id', $this->included->id)
            ->assertJsonPath('items.0.quantity', 1)
            ->assertJsonPath('subtotal', 5000);

        foreach ([1, 2, 50] as $quantity) {
            $this->postJson('/api/v1/cart/calculate', $this->quote([
                'items' => [['product_id' => $this->included->id, 'quantity' => $quantity, 'options' => []]],
            ]))->assertUnprocessable()->assertJsonValidationErrors('items.0.product_id');
        }

        $this->postJson('/api/v1/cart/calculate', $this->quote([
            'items' => [['product_id' => $this->outside->id, 'quantity' => 1, 'options' => []]],
        ]))->assertUnprocessable()->assertJsonValidationErrors('items.0.product_id');

        $empty = $this->fixturePackage('gift_bundle', null, ['slug' => 'empty-bundle']);
        $this->occasion->packages()->attach($empty->id);
        $this->postJson('/api/v1/cart/calculate', $this->quote([
            'package_slug' => $empty->slug,
        ]))->assertUnprocessable()->assertJsonValidationErrors('package_slug');

        $this->standard->items()->create([
            'product_id' => $this->extra->id, 'quantity' => 1, 'selected_options' => [],
        ]);
        $this->postJson('/api/v1/cart/calculate', $this->quote())
            ->assertUnprocessable()->assertJsonValidationErrors('service_package_slug');
    }

    public function test_invalid_presets_and_inactive_bundled_products_are_rejected(): void
    {
        $preset = $this->bundle->items()->sole();
        $preset->update(['selected_options' => [999999 => 888888]]);
        $this->postJson('/api/v1/cart/calculate', $this->quote())
            ->assertUnprocessable()->assertJsonValidationErrors('package_slug');

        $attribute = $this->included->attributes()->create(['name' => 'Packaging', 'is_required' => true]);
        $option = $attribute->options()->create(['label' => 'Gold', 'extra_price_etb' => 200, 'extra_price_usd' => 4]);
        $preset->update(['selected_options' => [
            sprintf('+%d', $attribute->id) => $option->id,
            $attribute->id => $option->id,
        ]]);
        $this->postJson('/api/v1/cart/calculate', $this->quote())
            ->assertUnprocessable()->assertJsonValidationErrors('package_slug');

        $preset->update(['selected_options' => []]);
        $this->included->update(['is_active' => false]);
        $this->postJson('/api/v1/cart/calculate', $this->quote())
            ->assertUnprocessable()->assertJsonValidationErrors('package_slug');

    }

    public function test_duplicate_bundle_products_are_rejected_by_the_schema(): void
    {
        $this->expectException(QueryException::class);
        $this->bundle->items()->create([
            'product_id' => $this->included->id, 'quantity' => 1, 'selected_options' => [],
        ]);
    }

    public function test_extra_options_and_combined_stock_are_server_authoritative(): void
    {
        $attribute = $this->extra->attributes()->create(['name' => 'Packaging', 'is_required' => true]);
        $gold = $attribute->options()->create([
            'label' => 'Gold', 'extra_price_etb' => 200, 'extra_price_usd' => 4,
        ]);
        $silver = $attribute->options()->create([
            'label' => 'Silver', 'extra_price_etb' => 100, 'extra_price_usd' => 2,
        ]);
        $items = [
            ['product_id' => $this->extra->id, 'quantity' => 2, 'options' => [$attribute->id => $gold->id]],
            ['product_id' => $this->extra->id, 'quantity' => 3, 'options' => [$attribute->id => $silver->id]],
        ];

        $response = $this->postJson('/api/v1/cart/calculate', $this->quote(['items' => $items]))
            ->assertOk()->assertJson([
                'subtotal' => 9450, 'package_fee' => 1000,
                'service_fee' => 500, 'delivery_fee' => 100, 'total' => 11050,
            ]);
        $response->assertJsonCount(3, 'items')
            ->assertJsonPath('items.1.unit_price', 950)
            ->assertJsonPath('items.1.total', 1900)
            ->assertJsonPath('items.2.unit_price', 850)
            ->assertJsonPath('items.2.total', 2550);

        foreach ([
            [],
            [$attribute->id => 999999],
            [$attribute->id => 'not-an-id'],
            [999999 => $gold->id],
            [sprintf('+%d', $attribute->id) => $gold->id, $attribute->id => $silver->id],
        ] as $options) {
            $this->postJson('/api/v1/cart/calculate', $this->quote([
                'items' => [['product_id' => $this->extra->id, 'quantity' => 1, 'options' => $options]],
            ]))->assertUnprocessable()->assertJsonValidationErrors('items.1.options');
        }

        $this->postJson('/api/v1/cart/calculate', $this->quote([
            'items' => [
                ['product_id' => $this->extra->id, 'quantity' => 6, 'options' => [$attribute->id => $gold->id]],
                ['product_id' => $this->extra->id, 'quantity' => 5, 'options' => [$attribute->id => $silver->id]],
            ],
        ]))->assertUnprocessable()->assertJsonValidationErrors('items.1.quantity');

        $order = app(OrderPricing::class)->place($this->checkoutPayload(['items' => $items]), $this->customer->id, 'demo');
        $this->assertSame(3, $order->items()->count());
        $this->assertEquals(9450, $order->subtotal);
        $this->assertEquals(11050, $order->total_amount);
        $this->assertEquals(2400, $order->cost_gift_procurement);
        $this->assertSame(
            [$attribute->id => $gold->id],
            $order->items()->orderBy('id')->get()[1]->selected_options,
        );
    }

    public function test_usd_quote_uses_independent_bundle_tier_and_artist_prices(): void
    {
        $this->postJson('/api/v1/cart/calculate', $this->quote([
            'currency' => 'USD',
            'service_package_slug' => $this->vip->slug,
            'artist_id' => $this->artist->id,
            'artist_service' => 'Live Song',
            'items' => [['product_id' => $this->extra->id, 'quantity' => 1, 'options' => []]],
        ]))->assertOk()->assertJson([
            'currency' => 'USD', 'subtotal' => 120, 'package_fee' => 18,
            'service_fee' => 45, 'artist_fee' => 63, 'delivery_fee' => 2, 'total' => 248,
        ]);
    }

    public function test_multiple_bundles_use_only_the_selected_complete_list_and_fee(): void
    {
        $basic = $this->fixturePackage('gift_bundle', null, [
            'name' => 'Basic Bundle', 'slug' => 'basic-bundle', 'price_etb' => 1200,
        ]);
        $basic->items()->create([
            'product_id' => $this->extra->id, 'quantity' => 2, 'selected_options' => [],
        ]);
        $this->occasion->packages()->attach($basic->id);

        $this->postJson('/api/v1/cart/calculate', $this->quote([
            'package_slug' => $basic->slug,
        ]))->assertOk()->assertJson([
            'subtotal' => 1500, 'package_fee' => 1200, 'service_fee' => 500,
            'artist_fee' => 0, 'delivery_fee' => 100, 'total' => 3300,
        ])->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.product_id', $this->extra->id)
            ->assertJsonPath('items.0.quantity', 2);
    }

    public function test_checkout_stores_direct_relationships_and_itemizes_chapa_invoices(): void
    {
        Http::fake(['*' => Http::response([
            'status' => 'success',
            'data' => ['checkout_url' => 'https://checkout.chapa.co/test-checkout', 'mode' => 'test'],
        ])]);

        $payload = $this->checkoutPayload([
            'items' => [['product_id' => $this->extra->id, 'quantity' => 2, 'options' => []]],
        ]);
        $this->postJson('/api/v1/checkout/chapa/initialize', $payload)
            ->assertCreated()->assertJson(['total' => 8100]);
        $this->postJson('/api/v1/checkout/chapa/initialize', $payload)
            ->assertCreated()->assertJson(['total' => 8100]);

        $order = Order::query()->with(['occasion', 'package', 'servicePackage', 'artist'])->sole();
        $this->assertSame($this->occasion->id, $order->occasion_id);
        $this->assertSame($this->bundle->id, $order->surprise_package_id);
        $this->assertSame($this->standard->id, $order->service_package_id);
        $this->assertNull($order->artist_id);
        $this->assertSame(ArtistBookingStatus::NotRequired, $order->artist_booking_status);
        $this->assertEquals(1000, $order->package_fee);
        $this->assertEquals(500, $order->service_fee);
        $this->assertEquals(8100, $order->total_amount);
        $this->assertSame(2, $order->items()->count());
        $this->assertDatabaseCount('payment_transactions', 1);

        $tracking = StorefrontData::trackingOrder($order);
        $this->assertSame('Gena', $tracking['occasion']);
        $this->assertSame('Gena Family Bundle', $tracking['giftBundle']);
        $this->assertSame('Standard Surprise', $tracking['serviceTier']);
        $this->assertNull($tracking['artistName']);
        $demo = StorefrontData::demoPaymentOrder($order);
        $this->assertEquals(500, $demo['serviceFee']);
        $this->assertSame('Standard Surprise', $demo['serviceTier']['name']);

        Http::assertSentCount(1);
        Http::assertSent(function ($request): bool {
            $invoices = $request['meta']['invoices'] ?? [];

            return $request['amount'] === '8100.00'
                && str_contains($request['customization']['description'], 'Gena')
                && collect($invoices)->contains(fn (array $invoice): bool => $invoice['key'] === 'Gena · Gena Family Bundle' && $invoice['value'] === '1,000.00')
                && collect($invoices)->contains(fn (array $invoice): bool => $invoice['key'] === 'Standard Surprise' && $invoice['value'] === '500.00');
        });
    }

    public function test_default_and_explicit_offers_use_split_delivery_and_independent_artist_prices(): void
    {
        $greeting = $this->fixtureArtistService('Personal Greeting & Gift Handover');
        $greetingOffer = $this->artist->serviceOffers()->create([
            'artist_service_id' => $greeting->id,
            'price_etb' => 1200, 'price_usd' => 24, 'sort_order' => 1, 'is_active' => true,
        ]);
        $liveOffer = $this->artist->serviceOffers()->with('service')
            ->where('artist_service_id', $this->vip->default_artist_service_id)->sole();
        $this->bundle->update(['delivery_fee_etb' => 125, 'delivery_fee_usd' => 3]);
        $this->vip->update(['delivery_fee_etb' => 250, 'delivery_fee_usd' => 5]);
        // Legacy shared fees are retained for migration history, not new quotes.
        $this->artist->update(['participation_fee_etb' => 9999, 'participation_fee_usd' => 999]);

        $this->postJson('/api/v1/cart/calculate', $this->quote([
            'service_package_slug' => $this->vip->slug,
            'artist_id' => $this->artist->id,
        ]))->assertOk()->assertJson([
            'subtotal' => 5000, 'package_fee' => 1000, 'service_fee' => 2500,
            'artist_fee' => 3500, 'delivery_fee' => 375,
            'bundle_delivery_fee' => 125, 'service_delivery_fee' => 250, 'total' => 12375,
            'artist' => [
                'id' => $this->artist->id,
                'service_id' => $liveOffer->artist_service_id,
                'service_name' => 'Live Song',
                'service_reference' => $liveOffer->service->slug,
            ],
        ]);

        $this->postJson('/api/v1/cart/calculate', $this->quote([
            'service_package_slug' => $this->vip->slug,
            'artist_id' => $this->artist->id,
            'artist_service_id' => $greeting->id,
        ]))->assertOk()->assertJson([
            'artist_fee' => 1200, 'delivery_fee' => 375, 'total' => 10075,
            'artist' => ['service_id' => $greeting->id, 'service_name' => $greeting->name],
        ]);

        $this->postJson('/api/v1/cart/calculate', $this->quote([
            'service_package_slug' => $this->vip->slug,
            'artist_id' => $this->artist->id,
            'artist_service' => $greeting->slug,
        ]))->assertOk()->assertJson([
            'artist_fee' => 1200, 'total' => 10075,
            'artist' => ['service_id' => $greeting->id, 'service_reference' => $greeting->slug],
        ]);

        $this->postJson('/api/v1/cart/calculate', $this->quote([
            'currency' => 'USD', 'service_package_slug' => $this->vip->slug,
            'artist_id' => $this->artist->id,
            'artist_service_id' => $greeting->id, 'artist_service' => $greeting->slug,
        ]))->assertOk()->assertJson([
            'currency' => 'USD', 'subtotal' => 100, 'package_fee' => 18, 'service_fee' => 45,
            'artist_fee' => 24, 'delivery_fee' => 8,
            'bundle_delivery_fee' => 3, 'service_delivery_fee' => 5, 'total' => 195,
        ]);

        $otherArtist = $this->fixtureArtist([
            'name' => 'Other Priced Artist', 'slug' => 'other-priced-artist',
            'participation_fee_etb' => 9999, 'participation_fee_usd' => 999,
            'available_services' => [],
            'service_offers' => [
                ['service_id' => $liveOffer->artist_service_id, 'price_etb' => 700, 'price_usd' => 14],
                ['service_id' => $greeting->id, 'price_etb' => 800, 'price_usd' => 16],
            ],
        ]);
        $this->occasion->artists()->syncWithoutDetaching([$otherArtist->id]);
        $this->postJson('/api/v1/cart/calculate', $this->quote([
            'service_package_slug' => $this->vip->slug,
            'artist_id' => $otherArtist->id,
            'artist_service_id' => $greeting->id,
        ]))->assertOk()->assertJson(['artist_fee' => 800, 'total' => 9675]);

        foreach (['Live Song', $liveOffer->service->slug] as $mismatchedName) {
            $this->postJson('/api/v1/cart/calculate', $this->quote([
                'service_package_slug' => $this->vip->slug,
                'artist_id' => $this->artist->id,
                'artist_service_id' => $greeting->id,
                'artist_service' => $mismatchedName,
            ]))->assertUnprocessable()->assertJsonValidationErrors('artist_service');
        }

        $greetingOffer->update(['is_active' => false]);
        $this->postJson('/api/v1/cart/calculate', $this->quote([
            'service_package_slug' => $this->vip->slug,
            'artist_id' => $this->artist->id,
            'artist_service_id' => $greeting->id,
        ]))->assertUnprocessable()->assertJsonValidationErrors('artist_service');
    }

    public function test_checkout_preserves_offer_and_split_delivery_snapshots_in_tracking_and_payment(): void
    {
        config()->set('services.chapa.api_version', 'v1');
        $greeting = $this->fixtureArtistService('Personal Greeting & Gift Handover');
        $offer = $this->artist->serviceOffers()->create([
            'artist_service_id' => $greeting->id,
            'price_etb' => 1200, 'price_usd' => 24, 'sort_order' => 1, 'is_active' => true,
        ]);
        $this->bundle->update(['delivery_fee_etb' => 125, 'delivery_fee_usd' => 3]);
        $this->vip->update(['delivery_fee_etb' => 275, 'delivery_fee_usd' => 6]);
        Http::fake(['*' => Http::response([
            'status' => 'success',
            'data' => ['checkout_url' => 'https://checkout.chapa.co/test-checkout', 'mode' => 'test'],
        ])]);

        $this->postJson('/api/v1/checkout/chapa/initialize', $this->checkoutPayload([
            'service_package_slug' => $this->vip->slug,
            'artist_id' => $this->artist->id,
            'artist_service_id' => $greeting->id,
            'artist_service' => $greeting->slug,
        ]))->assertCreated()->assertJson(['total' => 10100]);

        $order = Order::query()->sole();
        $this->assertSame($greeting->id, $order->artist_service_id);
        $this->assertSame($greeting->name, $order->artist_service);
        $this->assertSame($greeting->slug, $order->artist_service_reference);
        $this->assertSame('1200.00', $order->artist_fee);
        $this->assertSame('125.00', $order->bundle_delivery_fee);
        $this->assertSame('275.00', $order->service_delivery_fee);
        $this->assertSame('400.00', $order->delivery_fee);
        $this->assertSame('10100.00', $order->total_amount);
        $this->assertSame('10100.00', $order->paymentTransactions()->sole()->amount);

        Http::assertSent(function ($request): bool {
            $invoices = $request['meta']['invoices'] ?? [];

            return $request['amount'] === '10100.00'
                && collect($invoices)->contains(fn (array $invoice): bool => $invoice['key'] === 'Assigned Artist · Personal Greeting & Gift Handover' && $invoice['value'] === '1,200.00')
                && collect($invoices)->contains(fn (array $invoice): bool => $invoice['key'] === 'Gift bundle delivery' && $invoice['value'] === '125.00')
                && collect($invoices)->contains(fn (array $invoice): bool => $invoice['key'] === 'Service tier delivery / equipment' && $invoice['value'] === '275.00');
        });

        $greeting->update(['name' => 'Renamed Service', 'slug' => 'renamed-service']);
        $offer->update(['price_etb' => 9999, 'price_usd' => 999]);
        $this->bundle->update(['price_etb' => 8888, 'delivery_fee_etb' => 888]);
        $this->vip->update(['price_etb' => 7777, 'delivery_fee_etb' => 777]);
        $order->refresh();
        $this->assertSame('Personal Greeting & Gift Handover', $order->artist_service);
        $this->assertSame('personal-greeting-gift-handover', $order->artist_service_reference);
        $this->assertSame('1200.00', $order->artist_fee);
        $this->assertSame('125.00', $order->bundle_delivery_fee);
        $this->assertSame('275.00', $order->service_delivery_fee);
        $this->assertSame('10100.00', $order->total_amount);

        $tracking = StorefrontData::trackingOrder($order->fresh());
        $this->assertSame('Personal Greeting & Gift Handover', $tracking['artistService']);
        $this->assertSame('personal-greeting-gift-handover', $tracking['artistServiceReference']);
        $this->assertSame(1200.0, $tracking['artistFee']);
        $this->assertSame(125.0, $tracking['bundleDeliveryFee']);
        $this->assertSame(275.0, $tracking['serviceDeliveryFee']);
        $this->assertSame(10100.0, $tracking['total']);
        $demo = StorefrontData::demoPaymentOrder($order->fresh());
        $this->assertSame('Personal Greeting & Gift Handover', $demo['artist']['service']);
        $this->assertSame('personal-greeting-gift-handover', $demo['artist']['serviceReference']);
        $this->assertSame(125.0, $demo['bundleDeliveryFee']);
        $this->assertSame(275.0, $demo['serviceDeliveryFee']);
        $this->assertSame(10100.0, $demo['total']);
    }

    public function test_legacy_aggregate_delivery_remains_visible_when_split_snapshots_are_zero(): void
    {
        $order = $this->fixtureOrder([
            'delivery_fee' => 175,
            'bundle_delivery_fee' => 0,
            'service_delivery_fee' => 0,
        ]);

        $this->assertSame([175.0, 0.0], StorefrontData::deliverySnapshot($order));
        $tracking = StorefrontData::trackingOrder($order);
        $this->assertSame(175.0, $tracking['deliveryFee']);
        $this->assertSame(175.0, $tracking['bundleDeliveryFee']);
        $this->assertSame(0.0, $tracking['serviceDeliveryFee']);
        $demo = StorefrontData::demoPaymentOrder($order);
        $this->assertSame(175.0, $demo['deliveryFee']);
        $this->assertSame(175.0, $demo['bundleDeliveryFee']);
        $this->assertSame(0.0, $demo['serviceDeliveryFee']);
    }

    public function test_checkout_key_reuses_only_an_identical_order_payload(): void
    {
        Http::fake(['*' => Http::response([
            'status' => 'success',
            'data' => ['checkout_url' => 'https://checkout.chapa.co/test-checkout', 'mode' => 'test'],
        ])]);
        $payload = $this->checkoutPayload();

        $first = $this->postJson('/api/v1/checkout/chapa/initialize', $payload)->assertCreated();
        $second = $this->postJson('/api/v1/checkout/chapa/initialize', $payload)->assertCreated();
        $this->assertSame($first->json('order_number'), $second->json('order_number'));
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('order_items', 1);
        $this->assertDatabaseCount('order_status_histories', 1);

        $payload['recipient']['name'] = 'Changed Recipient';
        $this->postJson('/api/v1/checkout/chapa/initialize', $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('checkout_key');
        $this->assertDatabaseCount('orders', 1);
        Http::assertSentCount(1);
    }

    public function test_artist_booking_is_persistent_and_prevents_a_second_order_for_the_same_date(): void
    {
        $firstPayload = $this->checkoutPayload([
            'service_package_slug' => $this->vip->slug,
            'artist_id' => $this->artist->id,
            'artist_service' => 'Live Song',
        ]);
        $first = app(OrderPricing::class)->place($firstPayload, $this->customer->id, 'demo');
        $this->assertSame(ArtistBookingStatus::Pending, $first->artist_booking_status);
        $this->assertSame('Live Song', $first->artist_service);

        $secondPayload = $this->checkoutPayload([
            'service_package_slug' => $this->vip->slug,
            'artist_id' => $this->artist->id,
            'artist_service' => 'Live Song',
        ]);
        try {
            app(OrderPricing::class)->place($secondPayload, $this->customer->id, 'demo');
            $this->fail('A second booking was accepted for the same artist and date.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('artist_id', $exception->errors());
        }

        $this->assertDatabaseCount('orders', 1);
    }

    /** @return array<string, mixed> */
    private function quote(array $overrides = []): array
    {
        return array_replace_recursive([
            'currency' => 'ETB',
            'items' => [],
            'checkout_mode' => 'occasion_bundle',
            'package_slug' => $this->bundle->slug,
            'service_package_slug' => $this->standard->slug,
            'occasion_slug' => 'gena',
            'artist_id' => null,
            'artist_service' => null,
            'delivery' => ['date' => now()->addDays(2)->toDateString()],
        ], $overrides);
    }

    /** @return array<string, mixed> */
    private function checkoutPayload(array $overrides = []): array
    {
        $data = $this->quote($overrides);
        $data['checkout_key'] = (string) Str::uuid();
        $data['buyer_mode'] = $data['buyer_mode'] ?? 'local';
        $data['buyer'] = [
            'name' => 'Buyer', 'email' => 'buyer@example.com', 'phone' => '+251911000000',
            'country' => $data['buyer_mode'] === 'local' ? 'Ethiopia' : 'United States',
            'city' => 'Addis Ababa',
        ];
        $data['recipient'] = ['name' => 'Recipient', 'phone' => '+251922000000', 'save' => false];
        $data['delivery'] = array_merge([
            'city' => 'Addis Ababa', 'sub_city' => 'Bole', 'address' => 'Test Address',
            'date' => now()->addDays(2)->toDateString(), 'time_window' => '10:00 - 12:00',
        ], $data['delivery'] ?? []);

        return $data;
    }
}
