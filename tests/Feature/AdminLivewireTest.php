<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Filament\Pages\Reports;
use App\Filament\Resources\OrderResource\Pages\ListOrders;
use App\Filament\Resources\OrderResource\Pages\ViewOrder;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\TestimonialShowcase;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class AdminLivewireTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_operations_manager_can_list_and_cancel_an_order_through_livewire(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('operations_manager');
        [$order, $product] = $this->createPaidOrderWithCommittedStock();
        $this->actingAs($user);

        Livewire::test(ListOrders::class)
            ->assertSuccessful()
            ->assertCanSeeTableRecords([$order]);

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->assertSuccessful()
            ->callAction('cancelOrder', data: [
                'internal_note' => 'Customer requested cancellation.',
                'notify_customer' => false,
            ])
            ->assertHasNoActionErrors();

        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);
        $this->assertSame(5, $product->fresh()->stock_quantity);
        $this->assertNotNull($order->fresh()->inventory_restocked_at);
        $this->assertDatabaseHas('order_status_histories', [
            'order_id' => $order->id,
            'status' => OrderStatus::Cancelled->value,
            'internal_note' => 'Customer requested cancellation.',
            'changed_by' => $user->id,
        ]);
    }

    public function test_showcase_publication_requires_consent_and_preserves_private_proof(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        Storage::disk('local')->put('proof/reaction.webp', 'private-proof');
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('operations_manager');
        [$order] = $this->createPaidOrderWithCommittedStock();
        $this->actingAs($user);
        $data = [
            'proof_media_paths' => ['proof/reaction.webp'],
            'publish_to_showcase' => true,
            'showcase_title' => 'A shared celebration',
            'showcase_quote' => 'The customer approved this quote and image.',
            'showcase_consent' => false,
        ];

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->callAction('uploadDeliveryProof', data: $data)
            ->assertHasActionErrors(['showcase_consent']);
        $this->assertSame([], $order->fresh()->proof_media_paths ?? []);
        $this->assertDatabaseCount('testimonials_showcases', 0);
        Storage::disk('public')->assertDirectoryEmpty('showcase');

        $data['showcase_consent'] = true;
        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->callAction('uploadDeliveryProof', data: $data)
            ->assertHasNoActionErrors();

        $this->assertSame(['proof/reaction.webp'], $order->fresh()->proof_media_paths);
        $showcase = TestimonialShowcase::query()->sole();
        $this->assertTrue($showcase->is_approved);
        $this->assertStringStartsWith('showcase/', $showcase->media_path);
        $this->assertNotSame('proof/reaction.webp', $showcase->media_path);
        $this->assertSame('private-proof', Storage::disk('local')->get('proof/reaction.webp'));
        $this->assertSame('private-proof', Storage::disk('public')->get($showcase->media_path));
        Storage::disk('public')->assertMissing('proof/reaction.webp');
        $this->assertDatabaseHas('order_status_histories', [
            'order_id' => $order->id,
            'changed_by' => $user->id,
            'internal_note' => 'Proof uploaded by '.$user->name.'; public showcase consent and approval confirmed by '.$user->name,
        ]);
    }

    public function test_finance_auditor_can_render_reports_but_not_workflow_actions(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('finance_auditor');
        [$order] = $this->createPaidOrderWithCommittedStock();
        $this->actingAs($user);

        Livewire::test(Reports::class)->assertSuccessful();

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->assertSuccessful()
            ->assertActionHidden('advanceStage')
            ->assertActionHidden('cancelOrder')
            ->assertActionHidden('uploadDeliveryProof');

        $this->assertSame(OrderStatus::PaymentConfirmed, $order->fresh()->status);
    }

    /** @return array{0: Order, 1: Product} */
    private function createPaidOrderWithCommittedStock(): array
    {
        $category = Category::create(['name' => 'Flowers', 'slug' => 'flowers']);
        $product = Product::create([
            'category_id' => $category->id, 'name' => 'Roses', 'slug' => 'roses', 'sku' => 'ROSES',
            'short_description' => 'Roses', 'description' => 'Roses', 'price_etb' => 1000, 'price_usd' => 20,
            'stock_quantity' => 3, 'is_active' => true,
        ]);
        $order = Order::create([
            'order_number' => 'KG-LIVEWIRE-0001',
            'buyer_mode' => 'local', 'buyer_name' => 'Test Buyer',
            'buyer_email' => 'buyer@example.com', 'buyer_phone' => '+251911000000', 'buyer_country' => 'Ethiopia',
            'recipient_name' => 'Test Recipient', 'recipient_phone' => '+251922000000',
            'delivery_city' => 'Addis Ababa', 'sub_city' => 'Bole',
            'delivery_date' => now()->addDay()->toDateString(), 'delivery_time_window' => '10:00 - 12:00',
            'currency' => 'ETB', 'subtotal' => 2000, 'delivery_fee' => 100, 'total_amount' => 2100,
            'payment_status' => PaymentStatus::Paid, 'status' => OrderStatus::PaymentConfirmed,
            'inventory_committed_at' => now(),
        ]);
        $order->items()->create([
            'product_id' => $product->id, 'product_name' => $product->name, 'quantity' => 2,
            'unit_price' => 1000, 'total_price' => 2000,
        ]);

        return [$order, $product];
    }
}
