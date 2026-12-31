<?php

namespace Tests\Feature;

use App\Enums\ArtistBookingStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Filament\Pages\Reports;
use App\Filament\Resources\OrderResource\Pages\EditOrder;
use App\Filament\Resources\OrderResource\Pages\ListOrders;
use App\Filament\Resources\OrderResource\Pages\ViewOrder;
use App\Mail\OrderPaymentConfirmed;
use App\Mail\OrderStatusUpdated;
use App\Models\Artist;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\TestimonialShowcase;
use App\Models\User;
use App\Services\ManualPaymentConfirmation;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Testing\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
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
        Storage::fake('tmp-for-tests');
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('operations_manager');
        [$order] = $this->createPaidOrderWithCommittedStock();
        $this->actingAs($user);

        $component = Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->mountAction('uploadDeliveryProof')
            ->set('mountedActions.0.data.proof_media_paths', [File::image('reaction.png', 24, 24)])
            ->set('mountedActions.0.data.publish_to_showcase', true)
            ->set('mountedActions.0.data.showcase_title', 'A shared celebration')
            ->set('mountedActions.0.data.showcase_quote', 'The customer approved this quote and image.')
            ->set('mountedActions.0.data.showcase_consent', false)
            ->callMountedAction()
            ->assertHasActionErrors(['showcase_consent']);
        $this->assertSame([], $order->fresh()->proof_media_paths ?? []);
        $this->assertDatabaseCount('testimonials_showcases', 0);
        Storage::disk('public')->assertDirectoryEmpty('showcase');

        $component->set('mountedActions.0.data.showcase_consent', true)
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $paths = $order->fresh()->proof_media_paths ?? [];
        $this->assertCount(1, $paths);
        $this->assertStringStartsWith('proof/', $paths[0]);
        $this->assertStringEndsWith('.webp', $paths[0]);
        $showcase = TestimonialShowcase::query()->sole();
        $this->assertTrue($showcase->is_approved);
        $this->assertStringStartsWith('showcase/', $showcase->media_path);
        $this->assertNotSame($paths[0], $showcase->media_path);
        $this->assertSame(Storage::disk('local')->get($paths[0]), Storage::disk('public')->get($showcase->media_path));
        Storage::disk('public')->assertMissing($paths[0]);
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

    public function test_finance_auditor_cannot_see_or_call_operational_order_actions(): void
    {
        $auditor = User::factory()->create(['is_active' => true]);
        $auditor->assignRole('finance_auditor');
        [$order] = $this->createPaidOrderWithCommittedStock();
        $order->update(['status' => OrderStatus::OrderReceived, 'payment_status' => PaymentStatus::Pending]);

        $this->actingAs($auditor);
        Livewire::test(ListOrders::class)
            ->assertTableActionHidden('confirmManualPayment', $order)
            ->assertTableActionHidden('assignDelivery', $order)
            ->assertTableActionHidden('updateArtistBooking', $order);
        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->assertActionHidden('confirmManualPayment')
            ->assertActionHidden('assignDelivery')
            ->assertActionHidden('updateArtistBooking');

        $this->assertFalse($auditor->can('update_order'));
        $this->assertFalse($auditor->can('advance_order_stage'));
        $this->assertFalse($auditor->can('manage_artist_bookings'));

        try {
            app(ManualPaymentConfirmation::class)->confirm(
                $order, $auditor, 'OFFLINE-REF', 'Finance verification', true,
            );
            $this->fail('A finance auditor confirmed a manual payment.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        $this->assertSame(PaymentStatus::Pending, $order->fresh()->payment_status);
    }

    public function test_manual_confirmation_requires_explicit_confirmation_audit_and_persists_reference(): void
    {
        Mail::fake();
        $manager = User::factory()->create(['is_active' => true]);
        $manager->assignRole('operations_manager');
        [$order, $product] = $this->createPaidOrderWithCommittedStock();
        $order->update([
            'status' => OrderStatus::OrderReceived,
            'payment_status' => PaymentStatus::Pending,
            'payment_gateway' => 'chapa',
            'payment_reference' => null,
            'paid_at' => null,
            'inventory_committed_at' => null,
        ]);
        $stock = $product->fresh()->stock_quantity;
        $this->actingAs($manager);

        Livewire::test(ListOrders::class)
            ->assertTableActionVisible('confirmManualPayment', $order)
            ->callTableAction('confirmManualPayment', $order, [
                'payment_reference' => 'TELLER-123',
                'confirmed' => false,
                'internal_note' => 'Finance verified at branch.',
            ])->assertHasActionErrors(['confirmed']);
        $this->assertSame(PaymentStatus::Pending, $order->fresh()->payment_status);

        Livewire::test(ListOrders::class)
            ->callTableAction('confirmManualPayment', $order, [
                'payment_reference' => 'TELLER-123',
                'confirmed' => true,
                'internal_note' => 'Finance verified at branch.',
                'notify_customer' => true,
            ])->assertHasNoActionErrors();

        $paid = $order->fresh();
        $this->assertSame(PaymentStatus::Paid, $paid->payment_status);
        $this->assertSame('TELLER-123', $paid->payment_reference);
        $this->assertSame('manual', $paid->payment_gateway);
        $this->assertNotNull($paid->paid_at);
        $this->assertSame(OrderStatus::PaymentConfirmed, $paid->status);
        $this->assertSame($stock - 2, $product->fresh()->stock_quantity);
        $history = $paid->histories()->latest('id')->first();
        $this->assertSame($manager->id, $history->changed_by);
        $this->assertStringContainsString('TELLER-123', $history->internal_note);
        $this->assertStringContainsString('Finance verified at branch.', $history->internal_note);
        Mail::assertSent(OrderPaymentConfirmed::class, 1);
        Mail::assertSent(OrderPaymentConfirmed::class, function (OrderPaymentConfirmed $mail): bool {
            $this->assertStringContainsString('TELLER-123', $mail->render());

            return true;
        });
        $this->assertNotNull($paid->fresh()->payment_receipt_sent_at);

        $this->expectException(ValidationException::class);
        app(ManualPaymentConfirmation::class)->confirm($paid, $manager, 'TELLER-123', 'Replay', true);
    }

    public function test_delivery_assignment_is_rbac_checked_and_audited(): void
    {
        $manager = User::factory()->create(['is_active' => true]);
        $manager->assignRole('operations_manager');
        [$order] = $this->createPaidOrderWithCommittedStock();
        $this->actingAs($manager);

        Livewire::test(ListOrders::class)
            ->assertTableActionVisible('assignDelivery', $order)
            ->callTableAction('assignDelivery', $order, [
                'delivery_person_name' => 'Bole Driver',
                'delivery_person_phone' => '+251911222333',
                'internal_note' => 'Assigned to Bole route.',
            ])->assertHasNoActionErrors();

        $assigned = $order->fresh();
        $this->assertSame('Bole Driver', $assigned->delivery_person_name);
        $this->assertSame('+251911222333', $assigned->delivery_person_phone);
        $this->assertSame(OrderStatus::PaymentConfirmed, $assigned->status);
        $history = $assigned->histories()->latest('id')->first();
        $this->assertSame($manager->id, $history->changed_by);
        $this->assertNull($history->public_note);
        $this->assertStringContainsString('Bole Driver', $history->internal_note);
        $this->assertStringContainsString('Assigned to Bole route.', $history->internal_note);
    }

    public function test_artist_confirmation_rejects_same_date_booking_conflicts(): void
    {
        $manager = User::factory()->create(['is_active' => true]);
        $manager->assignRole('operations_manager');
        $artist = Artist::create([
            'name' => 'Teddy Afa',
            'slug' => 'teddy-afa',
            'role_type' => 'musician',
            'bio' => 'A local artist.',
            'available_services' => ['Saxophone performance'],
            'participation_fee_etb' => 1000,
            'participation_fee_usd' => 20,
            'is_available' => true,
        ]);
        $deliveryDate = now()->addDays(3)->toDateString();
        $vip = $this->fixturePackage('service_tier', 'vip', ['slug' => 'vip-surprise']);
        [$order] = $this->createPaidOrderWithCommittedStock([
            'service_package_id' => $vip->id,
            'artist_id' => $artist->id,
            'artist_booking_status' => ArtistBookingStatus::Pending,
            'artist_service' => 'Saxophone performance',
            'delivery_date' => $deliveryDate,
        ]);
        $order->occasion->artists()->syncWithoutDetaching([$artist->id]);
        $conflict = $order->replicate();
        $conflict->order_number = 'KG-LIVEWIRE-CONFLICT';
        $conflict->artist_booking_status = ArtistBookingStatus::Confirmed;
        $conflict->save();
        $this->actingAs($manager);

        $component = Livewire::test(EditOrder::class, ['record' => $order->getRouteKey()])
            ->assertActionVisible('updateArtistBooking')
            ->callAction('updateArtistBooking', [
                'artist_booking_status' => ArtistBookingStatus::Confirmed->value,
                'internal_note' => 'Confirming requested performance.',
            ]);
        $component->assertHasErrors(['artist_booking_status']);

        $this->assertSame(ArtistBookingStatus::Pending, $order->fresh()->artist_booking_status);
        $this->assertSame(0, $order->histories()->count());
    }

    public function test_proof_upload_rejects_a_client_submitted_path_from_another_order(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        Storage::disk('local')->put('proof/another-orders-private.webp', 'not-owned');
        $manager = User::factory()->create(['is_active' => true]);
        $manager->assignRole('operations_manager');
        [$order] = $this->createPaidOrderWithCommittedStock();
        $this->actingAs($manager);

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->callAction('uploadDeliveryProof', data: [
                'proof_media_paths' => ['proof/another-orders-private.webp'],
                'publish_to_showcase' => false,
            ])
            ->assertHasActionErrors(['proof_media_paths']);

        $this->assertSame([], $order->fresh()->proof_media_paths ?? []);
        $this->assertDatabaseCount('testimonials_showcases', 0);
    }

    public function test_real_temporary_image_and_video_uploads_are_stored_privately(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        Storage::fake('tmp-for-tests');
        $manager = User::factory()->create(['is_active' => true]);
        $manager->assignRole('operations_manager');
        [$order] = $this->createPaidOrderWithCommittedStock();
        $this->actingAs($manager);

        $image = File::image('reaction.png', 24, 24);
        $videoContents = file_get_contents(public_path('media/kima-hero.mp4')).str_repeat("\0", 13 * 1024 * 1024);
        $video = File::createWithContent('reaction.mp4', $videoContents)
            ->mimeType('video/mp4');

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->mountAction('uploadDeliveryProof')
            ->set('mountedActions.0.data.proof_media_paths', [$image, $video])
            ->set('mountedActions.0.data.publish_to_showcase', false)
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $paths = $order->fresh()->proof_media_paths ?? [];
        $this->assertCount(2, $paths);
        $this->assertStringEndsWith('.webp', $paths[0]);
        $this->assertStringEndsWith('.mp4', $paths[1]);
        foreach ($paths as $path) {
            $this->assertStringStartsWith('proof/', $path);
            Storage::disk('local')->assertExists($path);
            Storage::disk('public')->assertMissing($path);
        }
        Storage::disk('local')->assertExists($paths[1]);
        $this->assertSame(
            $videoContents,
            Storage::disk('local')->get($paths[1]),
        );
    }

    public function test_signed_http_temporary_upload_feeds_the_private_proof_action(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        Storage::fake('tmp-for-tests');
        $manager = User::factory()->create(['is_active' => true]);
        $manager->assignRole('operations_manager');
        [$order] = $this->createPaidOrderWithCommittedStock();
        $this->actingAs($manager);

        $component = Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->mountAction('uploadDeliveryProof');
        $response = $this->post($this->signedLivewireUploadUrl(), [
            'files' => [File::image('reaction.png', 24, 24)],
        ], ['Accept' => 'application/json']);

        $response->assertOk()->assertJsonStructure(['paths']);
        $fileKey = (string) Str::uuid();
        $component->call(
            '_finishUpload',
            "mountedActions.0.data.proof_media_paths.{$fileKey}",
            [$response->json('paths.0')],
            false,
        )->assertHasNoErrors();
        $component->set('mountedActions.0.data.publish_to_showcase', false)
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $paths = $order->fresh()->proof_media_paths ?? [];
        $this->assertCount(1, $paths);
        $this->assertStringStartsWith('proof/', $paths[0]);
        Storage::disk('local')->assertExists($paths[0]);
        Storage::disk('public')->assertMissing($paths[0]);
        $this->assertDatabaseCount('testimonials_showcases', 0);
    }

    public function test_signed_http_endpoint_rejects_a_php_upload_error_without_storing_it(): void
    {
        Storage::fake('tmp-for-tests');
        Storage::fake('local');
        Storage::fake('public');
        $temporaryPath = tempnam(sys_get_temp_dir(), 'kima-upload-test-');
        $this->assertNotFalse($temporaryPath);
        file_put_contents($temporaryPath, 'rejected upload');

        try {
            $file = new UploadedFile(
                $temporaryPath,
                'reaction.png',
                'image/png',
                UPLOAD_ERR_INI_SIZE,
                true,
            );
            $response = $this->post($this->signedLivewireUploadUrl(), [
                'files' => [$file],
            ], ['Accept' => 'application/json']);

            $response->assertUnprocessable()
                ->assertJsonValidationErrors(['files.0']);
            $this->assertSame([], Storage::disk('tmp-for-tests')->allFiles('livewire-tmp'));
            Storage::disk('local')->assertDirectoryEmpty('/');
            Storage::disk('public')->assertDirectoryEmpty('/');
        } finally {
            @unlink($temporaryPath);
        }
    }

    public function test_tracking_shows_the_complete_guided_sequence_and_audits_the_next_stage(): void
    {
        $manager = User::factory()->create(['is_active' => true]);
        $manager->assignRole('operations_manager');
        [$order] = $this->createPaidOrderWithCommittedStock();
        $this->actingAs($manager);

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->assertSee('Tracking progress')
            ->assertSeeInOrder([
                'Order Received', 'Payment Confirmed', 'Order Accepted', 'Gift Preparation',
                'Surprise Arrangement', 'Out for Delivery / Event Live', 'Completed',
            ])
            ->assertActionVisible('advanceStage')
            ->callAction('advanceStage', data: [
                'public_note' => 'We have accepted your surprise order.',
                'internal_note' => 'Reviewed by operations.',
                'notify_customer' => false,
            ])
            ->assertHasNoActionErrors();

        $this->assertSame(OrderStatus::OrderAccepted, $order->fresh()->status);
        $this->assertDatabaseHas('order_status_histories', [
            'order_id' => $order->id,
            'status' => OrderStatus::OrderAccepted->value,
            'public_note' => 'We have accepted your surprise order.',
            'internal_note' => 'Reviewed by operations.',
            'changed_by' => $manager->id,
        ]);
    }

    public function test_order_acceptance_email_is_enabled_by_default(): void
    {
        Mail::fake();
        $manager = User::factory()->create(['is_active' => true]);
        $manager->assignRole('operations_manager');
        [$order] = $this->createPaidOrderWithCommittedStock();
        $this->actingAs($manager);

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->callAction('advanceStage', data: [
                'public_note' => 'We have accepted your surprise order.',
                'internal_note' => 'Reviewed by operations.',
            ])->assertHasNoActionErrors();

        $this->assertSame(OrderStatus::OrderAccepted, $order->fresh()->status);
        Mail::assertSent(OrderStatusUpdated::class, function (OrderStatusUpdated $mail) use ($order): bool {
            return $mail->hasTo('buyer@example.com')
                && $mail->envelope()->subject === "Kima order {$order->order_number}: Order Accepted";
        });
    }

    public function test_status_mail_failure_does_not_block_a_guided_admin_transition(): void
    {
        $manager = User::factory()->create(['is_active' => true]);
        $manager->assignRole('operations_manager');
        [$order] = $this->createPaidOrderWithCommittedStock();
        $this->actingAs($manager);
        Mail::shouldReceive('to')->once()->with('buyer@example.com')->andThrow(new RuntimeException('SMTP unavailable'));
        Log::shouldReceive('error')->once()->with(
            'Customer email could not be sent',
            \Mockery::on(fn (array $context): bool => ($context['type'] ?? null) === 'order_status_updated'
                && ($context['order_id'] ?? null) === $order->id
                && ($context['exception'] ?? null) === 'SMTP unavailable'),
        );

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->callAction('advanceStage', data: [
                'public_note' => 'We have accepted your surprise order.',
                'internal_note' => 'Reviewed by operations.',
                'notify_customer' => true,
            ])->assertHasNoActionErrors();

        $this->assertSame(OrderStatus::OrderAccepted, $order->fresh()->status);
        $this->assertDatabaseHas('order_status_histories', [
            'order_id' => $order->id,
            'status' => OrderStatus::OrderAccepted->value,
            'changed_by' => $manager->id,
        ]);
    }

    private function signedLivewireUploadUrl(): string
    {
        return URL::temporarySignedRoute(
            'livewire.upload-file',
            now()->addMinutes(5),
            absolute: false,
        );
    }

    /** @return array{0: Order, 1: Product} */
    private function createPaidOrderWithCommittedStock(array $orderAttributes = []): array
    {
        $category = Category::create(['name' => 'Flowers', 'slug' => 'flowers']);
        $product = Product::create([
            'category_id' => $category->id, 'name' => 'Roses', 'slug' => 'roses', 'sku' => 'ROSES',
            'short_description' => 'Roses', 'description' => 'Roses', 'price_etb' => 1000, 'price_usd' => 20,
            'stock_quantity' => 3, 'is_active' => true,
        ]);
        $order = $this->fixtureOrder(array_merge([
            'order_number' => 'KG-LIVEWIRE-0001',
            'buyer_mode' => 'local', 'buyer_name' => 'Test Buyer',
            'buyer_email' => 'buyer@example.com', 'buyer_phone' => '+251911000000', 'buyer_country' => 'Ethiopia',
            'recipient_name' => 'Test Recipient', 'recipient_phone' => '+251922000000',
            'delivery_city' => 'Addis Ababa', 'sub_city' => 'Bole',
            'delivery_date' => now()->addDay()->toDateString(), 'delivery_time_window' => '10:00 - 12:00',
            'currency' => 'ETB', 'subtotal' => 2000, 'delivery_fee' => 100, 'total_amount' => 2100,
            'payment_status' => PaymentStatus::Paid, 'status' => OrderStatus::PaymentConfirmed,
            'inventory_committed_at' => now(),
        ], $orderAttributes));
        $order->items()->create([
            'product_id' => $product->id, 'product_name' => $product->name, 'quantity' => 2,
            'unit_price' => 1000, 'total_price' => 2000,
        ]);

        return [$order, $product];
    }
}
