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
        if ($status !== OrderStatus::Cancelled) {
            if ($status !== $order->status->next()) {
                throw ValidationException::withMessages(['status' => 'Orders must advance through each tracking stage in sequence.']);
            }
            if ($order->payment_status !== PaymentStatus::Paid) {
                throw ValidationException::withMessages(['status' => 'Payment must be verified before fulfillment.']);
            }
        }

        if ($status === OrderStatus::PaymentConfirmed && ! $order->inventory_committed_at) {
            app(OrderInventory::class)->commit($order);
        }

        $order->status = $status;
        $order->save();

        return $order->histories()->create([
            'status' => $status,
            'public_note' => $publicNote ?? $status->publicNote(),
            'internal_note' => $internalNote,
            'changed_by' => $changedBy,
        ]);
    }
}
