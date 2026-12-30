<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\InventoryException;
use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DemoPaymentService
{
    /**
     * The simulator is deliberately unavailable in every deployed or
     * credentialed environment. Local demo and real Chapa test checkout are
     * separate configurations, never two ways to pay the same order.
     */
    public function available(): bool
    {
        return app()->environment('local')
            && ! app()->isProduction()
            && (bool) config('services.chapa.demo_enabled', false)
            && strtolower((string) config('services.chapa.mode')) === 'test'
            && blank(config('services.chapa.secret_key'))
            && blank(config('services.chapa.public_key'));
    }

    public function requireAvailable(): void
    {
        abort_unless($this->available(), 404);
    }

    public function simulate(Order $order, string $outcome): Order
    {
        $this->requireAvailable();
        if (! in_array($outcome, ['success', 'failed'], true)) {
            throw ValidationException::withMessages(['outcome' => 'Choose a supported demo outcome.']);
        }

        return DB::transaction(function () use ($order, $outcome): Order {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            if ($locked->payment_gateway !== 'demo') {
                throw ValidationException::withMessages(['checkout' => 'This order does not use the local demo simulator.']);
            }
            if ($outcome === 'success' && $locked->payment_status === PaymentStatus::Paid) {
                return $locked->fresh();
            }
            if ($locked->status !== OrderStatus::OrderReceived) {
                throw ValidationException::withMessages(['checkout' => 'This demo order has already moved beyond payment.']);
            }

            if ($outcome === 'failed') {
                if ($locked->payment_status === PaymentStatus::Paid) {
                    throw ValidationException::withMessages(['checkout' => 'A completed demo payment cannot be changed to failed.']);
                }
                if ($locked->payment_status !== PaymentStatus::Failed) {
                    $locked->update(['payment_status' => PaymentStatus::Failed]);
                    $locked->histories()->create([
                        'status' => $locked->status,
                        'public_note' => 'Local demo only: the simulated payment was declined. No money moved and the order is not confirmed.',
                        'internal_note' => 'Local demo simulator recorded a declined outcome.',
                    ]);
                }

                return $locked->fresh();
            }

            $reference = 'DEMO-'.Str::upper(Str::random(20));
            $locked->forceFill([
                'payment_status' => PaymentStatus::Paid,
                'payment_reference' => $reference,
                'paid_at' => now(),
            ])->save();

            try {
                app(OrderWorkflow::class)->transition(
                    $locked,
                    OrderStatus::PaymentConfirmed,
                    'Local demo only: a simulated payment was recorded. No real charge occurred.',
                    "Local demo reference: {$reference}. No Chapa request or real payment verification occurred.",
                );
            } catch (InventoryException $exception) {
                $locked->histories()->create([
                    'status' => $locked->status,
                    'public_note' => 'Local demo payment was recorded, but gift availability needs review. No real charge occurred.',
                    'internal_note' => 'Demo inventory review: '.$exception->getMessage()." Reference: {$reference}",
                ]);
                Log::warning('Local demo payment needs inventory review', ['order_id' => $locked->id]);
            }

            return $locked->fresh();
        });
    }
}
