<?php

namespace Tests\Feature;

use App\Filament\Resources\CategoryResource\Pages\ManageCategories;
use App\Models\Artist;
use App\Models\Category;
use App\Models\Occasion;
use App\Models\Order;
use App\Models\PackageAddon;
use App\Models\Product;
use App\Models\SurprisePackage;
use App\Models\TestimonialShowcase;
use App\Models\User;
use App\Support\StorefrontData;
use Database\Seeders\AmharicTranslationSeeder;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\OccasionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\ShowcaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Livewire\Livewire;
use Tests\TestCase;

class AmharicTranslationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(CatalogSeeder::class);
        $this->seed(OccasionSeeder::class);
        $this->seed(ShowcaseSeeder::class);
        $this->seed(AmharicTranslationSeeder::class);
    }

    public function test_starter_translations_preserve_canonical_content_and_are_idempotent(): void
    {
        $product = Product::query()->with(['category', 'attributes.options'])->where('slug', 'red-rose-gift-box')->sole();
        $this->assertSame('Red Rose Gift Box', $product->name);
        $this->assertSame('የቀይ ሮዝ ስጦታ ሳጥን', $product->name_am);
        $this->assertSame('ልደት', $product->occasions_am['Birthday']);
        $this->assertSame(1650.0, $product->priceFor('ETB'));

        $attribute = $product->attributes->firstWhere('name', 'Flower Count');
        $this->assertSame('የሮዝ ብዛት', $attribute?->name_am);
        $this->assertSame('ሃያ አራት ሮዝ', $attribute?->options->firstWhere('label', '24 Roses')?->label_am);
        $this->assertSame('24 Roses', $attribute?->options->firstWhere('label', '24 Roses')?->label);

        $package = SurprisePackage::query()->where('slug', 'vip-surprise')->sole();
        $this->assertSame('VIP Surprise', $package->name);
        $this->assertContains('Live song or message', $package->included_services);
        $this->assertSame('ቀጥታ ዘፈን ወይም መልዕክት', $package->included_services_am['Live song or message']);

        $artist = Artist::query()->where('slug', 'teddy-afa')->sole();
        $this->assertContains('Live Song Performance', $artist->available_services);
        $this->assertSame('የቀጥታ ዘፈን ትዕይንት', $artist->available_services_am['Live Song Performance']);

        $originalName = $product->name_am;
        $originalCount = Product::query()->count();
        $this->seed(AmharicTranslationSeeder::class);
        $this->assertSame($originalName, $product->fresh()->name_am);
        $this->assertSame($originalCount, Product::query()->count());
    }

    public function test_reseeding_does_not_overwrite_admin_translation_edits(): void
    {
        $product = Product::query()->where('slug', 'red-rose-gift-box')->sole();
        $product->forceFill([
            'name_am' => 'የአስተዳዳደር ትርጉም',
            'short_description_am' => 'የአስተዳዳደር አጭር መግለጫ',
        ])->save();

        $package = SurprisePackage::query()->where('slug', 'standard-surprise')->sole();
        $package->forceFill(['included_services_am' => ['Premium gift wrapping' => 'የአስተዳዳደር ማሸጊያ']])->save();

        $this->seed(AmharicTranslationSeeder::class);

        $this->assertSame('የአስተዳዳደር ትርጉም', $product->fresh()->name_am);
        $this->assertSame('የአስተዳዳደር አጭር መግለጫ', $product->fresh()->short_description_am);
        $this->assertSame(
            ['Premium gift wrapping' => 'የአስተዳዳደር ማሸጊያ'],
            $package->fresh()->included_services_am,
        );
    }

    public function test_storefront_payload_exposes_display_translations_with_canonical_ids_and_values(): void
    {
        $product = Product::query()->with(['category', 'attributes.options'])->where('slug', 'red-rose-gift-box')->sole();
        $payload = StorefrontData::product($product);
        $attribute = $product->attributes->firstWhere('name', 'Flower Count');
        $option = $attribute?->options->firstWhere('label', '24 Roses');

        $this->assertSame('Red Rose Gift Box', $payload['name']);
        $this->assertSame('red-rose-gift-box', $payload['slug']);
        $this->assertSame('የቀይ ሮዝ ስጦታ ሳጥን', $payload['translations']['am']['name']);
        $this->assertSame('አበቦች እና የአበባ ጥንቦች', $payload['translations']['am']['category']);
        $this->assertSame('የሮዝ ብዛት', $payload['translations']['am']['attributes'][$attribute->id]['name']);
        $this->assertSame('ሃያ አራት ሮዝ', $payload['translations']['am']['attributes'][$attribute->id]['options'][$option->id]['label']);
        $this->assertSame('Flower Count', $payload['attributes'][0]['name']);
        $this->assertSame(500.0, $payload['attributes'][0]['options'][1]['extraPriceEtb']);

        $this->get('/gifts/red-rose-gift-box')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('ProductDetail')
            ->where('product.name', 'Red Rose Gift Box')
            ->where('product.slug', 'red-rose-gift-box')
            ->where('product.translations.am.name', 'የቀይ ሮዝ ስጦታ ሳጥን'));

        $artist = Artist::query()->where('slug', 'teddy-afa')->sole();
        $artistPayload = StorefrontData::artist($artist);
        $this->assertSame('Live Song Performance', $artistPayload['services'][0]);
        $this->assertSame('የቀጥታ ዘፈን ትዕይንት', $artistPayload['translations']['am']['services']['Live Song Performance']);

        $package = SurprisePackage::query()->where('slug', 'vip-surprise')->sole();
        $buyer = User::factory()->create();
        $order = Order::create([
            'order_number' => 'KG-AMHARIC-TRACKING',
            'user_id' => $buyer->id,
            'buyer_mode' => 'local',
            'buyer_name' => 'Test Buyer',
            'buyer_email' => 'buyer@example.com',
            'buyer_phone' => '+251911000000',
            'buyer_country' => 'Ethiopia',
            'recipient_name' => 'Customer Entered Name',
            'recipient_phone' => '+251922000000',
            'delivery_city' => 'Addis Ababa',
            'sub_city' => 'Customer Entered Sub City',
            'delivery_date' => now()->addDay()->toDateString(),
            'delivery_time_window' => '14:00 - 16:00',
            'surprise_package_id' => $package->id,
            'artist_id' => $artist->id,
            'artist_booking_status' => 'confirmed',
            'artist_service' => 'Live Song Performance',
            'currency' => 'ETB',
            'payment_status' => 'paid',
            'status' => 'surprise_arrangement',
        ]);
        $order->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'selected_options' => [$attribute->id => $option->id],
            'quantity' => 1,
            'unit_price' => 1650,
            'total_price' => 1650,
        ]);
        $addon = PackageAddon::query()->where('name', 'Handwritten Greeting Card')->sole();
        $order->addons()->create([
            'package_addon_id' => $addon->id,
            'name' => $addon->name,
            'unit_price' => 150,
        ]);

        $tracking = StorefrontData::trackingOrder($order);
        $this->assertSame('VIP Surprise', $tracking['package']);
        $this->assertSame('Teddy Afa', $tracking['artistName']);
        $this->assertSame('Live Song Performance', $tracking['artistService']);
        $this->assertSame('Customer Entered Sub City', $tracking['subCity']);
        $this->assertSame('ቪአይፒ የድንገተኛ ደስታ ጥቅል', $tracking['translations']['am']['package']);
        $this->assertSame('ቴዲ አፋ', $tracking['translations']['am']['artistName']);
        $this->assertSame('የቀጥታ ዘፈን ትዕይንት', $tracking['translations']['am']['artistService']);

        $demo = StorefrontData::demoPaymentOrder($order);
        $this->assertSame('Red Rose Gift Box', $demo['items'][0]['name']);
        $this->assertSame(['Flower Count: 24 Roses'], $demo['items'][0]['options']);
        $this->assertSame('የቀይ ሮዝ ስጦታ ሳጥን', $demo['items'][0]['translations']['am']['name']);
        $this->assertSame('የሮዝ ብዛት: ሃያ አራት ሮዝ', $demo['items'][0]['translations']['am']['options']['Flower Count: 24 Roses']);
        $this->assertSame('VIP Surprise', $demo['package']['name']);
        $this->assertSame('ቪአይፒ የድንገተኛ ደስታ ጥቅል', $demo['package']['translations']['am']['name']);
        $this->assertSame('Handwritten Greeting Card', $demo['addons'][0]['name']);
        $this->assertSame('በእጅ የተጻፈ የእንኳን ደስ ያለዎት ካርድ', $demo['addons'][0]['translations']['am']['name']);
        $this->assertSame('Live Song Performance', $demo['artist']['service']);
        $this->assertSame('የቀጥታ ዘፈን ትዕይንት', $demo['artist']['translations']['am']['service']);

        $this->actingAs($buyer)->get('/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('dashboardOrders.0.package', 'VIP Surprise')
            ->where('dashboardOrders.0.statusKey', 'surprise_arrangement')
            ->where('dashboardOrders.0.translations.am.package', 'ቪአይፒ የድንገተኛ ደስታ ጥቅል'));

        $occasion = Occasion::query()->where('slug', 'wedding')->sole();
        $this->assertSame('ሰርግ', StorefrontData::occasion($occasion)['translations']['am']['name']);

        $moment = TestimonialShowcase::query()->with('artist')->where('title', 'A Birthday Across Borders')->sole();
        $momentPayload = StorefrontData::moment($moment);
        $this->assertSame('A Birthday Across Borders', $momentPayload['title']);
        $this->assertSame('በድንበሮች የሚሻገር ልደት', $momentPayload['translations']['am']['title']);
        $this->assertSame('ቴዲ አፋ', $momentPayload['translations']['am']['artistName']);
    }

    public function test_catalog_manager_can_save_amharic_content_in_admin(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('catalog_artist_manager');
        $this->actingAs($user);

        Livewire::test(ManageCategories::class)
            ->callAction('create', data: [
                'name' => 'Handmade Gifts', 'slug' => 'handmade-gifts',
                'description' => 'English description', 'image_path' => null,
                'sort_order' => 7, 'is_active' => true,
                'name_am' => 'በእጅ የተሰሩ ስጦታዎች',
                'description_am' => 'የአማርኛ መግለጫ',
            ])->assertHasNoActionErrors();

        $category = Category::query()->where('slug', 'handmade-gifts')->sole();
        $this->assertSame('Handmade Gifts', $category->name);
        $this->assertSame('በእጅ የተሰሩ ስጦታዎች', $category->name_am);
        $this->assertSame('የአማርኛ መግለጫ', $category->description_am);
    }
}
