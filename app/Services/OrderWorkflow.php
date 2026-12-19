<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\InventoryException;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderWorkflow
{
    public function advance(Order $order, ?string $publicNote = null, ?string $internalNote = null, ?int $changedBy = null): OrderStatusHistory
    {
        return DB::transaction(function () use ($order, $publicNote, $internalNote, $changedBy): OrderStatusHistory {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $next = $locked->status->next();

            if (! $next) {
                throw ValidationException::withMessages(['status' => 'This order has no further tracking stage.']);
            }

            if ($next === OrderStatus::PaymentConfirmed && $locked->payment_status !== PaymentStatus::Paid) {
                throw ValidationException::withMessages(['status' => 'Payment must be verified before confirming this stage.']);
            }

            try {
                return $this->transition($locked, $next, $publicNote, $internalNote, $changedBy);
            } catch (InventoryException $exception) {
                throw ValidationException::withMessages([
                    'status' => 'Inventory could not be committed: '.$exception->getMessage().' Restock or review the order before confirming it.',
                ]);
            }
        });
    }

    public function transition(
        Order $order,
        OrderStatus $status,
        ?string $publicNote = null,
        ?string $internalNote = null,
        ?int $changedBy = null,
    ): OrderStatusHistory {
        return DB::transaction(function () use ($order, $status, $publicNote, $internalNote, $changedBy): OrderStatusHistory {
            // Do not trust a stale Livewire/job model: the row lock and this
            // fresh state are the authority for sequence and terminal checks.
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (in_array($locked->status, [OrderStatus::Completed, OrderStatus::Cancelled], true)) {
                throw ValidationException::withMessages(['status' => 'A completed or cancelled order cannot be transitioned again.']);
            }

            if ($status !== OrderStatus::Cancelled) {
                if ($status !== $locked->status->next()) {
                    throw ValidationException::withMessages(['status' => 'Orders must advance through each tracking stage in sequence.']);
                }
                if ($locked->payment_status !== PaymentStatus::Paid) {
                    throw ValidationException::withMessages(['status' => 'Payment must be verified before fulfillment.']);
                }
            }

            if ($status === OrderStatus::PaymentConfirmed && ! $locked->inventory_committed_at) {
                app(OrderInventory::class)->commit($locked);
            }
            if ($status === OrderStatus::Cancelled) {
                app(OrderInventory::class)->restock($locked);
            }

            $locked->status = $status;
            $locked->save();

            return $locked->histories()->create([
                'status' => $status,
                'public_note' => $publicNote ?? $status->publicNote(),
                'internal_note' => $internalNote,
                'changed_by' => $changedBy,
            ]);
        });
    }
}
