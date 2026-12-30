<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\InventoryException;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class ManualPaymentConfirmation
{
    /** @return array{order: Order, history: ?OrderStatusHistory, inventoryReview: bool} */
    public function confirm(Order $order, User $user, string $reference, string $internalNote, bool $confirmed): array
    {
        abort_unless($user->can('update_order') && $user->can('advance_order_stage'), 403);
        $reference = trim($reference);
        $internalNote = trim($internalNote);
        if (strlen($reference) < 3 || strlen($reference) > 190) {
            throw ValidationException::withMessages(['payment_reference' => 'Enter a valid payment reference between 3 and 190 characters.']);
        }
        if ($internalNote === '') {
            throw ValidationException::withMessages(['internal_note' => 'Explain how this manual payment was verified.']);
        }
        if (! $confirmed) {
            throw ValidationException::withMessages(['confirmed' => 'Explicit confirmation is required.']);
        }

        return DB::transaction(function () use ($order, $user, $reference, $internalNote): array {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            if ($locked->payment_gateway === 'demo') {
                throw ValidationException::withMessages(['payment_reference' => 'Demo orders cannot be manually confirmed as real payments.']);
            }
            if ($locked->status !== OrderStatus::OrderReceived
                || ! in_array($locked->payment_status, [PaymentStatus::Pending, PaymentStatus::Failed], true)) {
                throw ValidationException::withMessages(['payment_reference' => 'Only a new pending or failed order can be manually confirmed.']);
            }
            if ($locked->paymentTransactions()->where('status', 'paid')->exists()) {
                throw ValidationException::withMessages(['payment_reference' => 'A paid transaction already exists. Review the duplicate payment instead of confirming this order manually.']);
            }
            if (Order::query()->where('payment_reference', $reference)->whereKeyNot($locked->id)->exists()) {
                throw ValidationException::withMessages(['payment_reference' => 'This payment reference is already attached to another order.']);
            }

            $locked->forceFill([
                'payment_gateway' => 'manual',
                'payment_status' => PaymentStatus::Paid,
                'payment_reference' => $reference,
                'paid_at' => now(),
            ])->save();

            $history = null;
            $inventoryReview = false;
            try {
                $history = app(OrderWorkflow::class)->transition(
                    $locked,
                    OrderStatus::PaymentConfirmed,
                    'Payment was confirmed by Kima Gifts. Your order is confirmed.',
                    "Manual payment reference: {$reference}. Verification: {$internalNote}",
                    $user->id,
                );
            } catch (InventoryException $exception) {
                $inventoryReview = true;
                $history = $locked->histories()->create([
                    'status' => $locked->status,
                    'public_note' => 'Payment was recorded. Our team is confirming gift availability before preparation.',
                    'internal_note' => "Manual payment reference: {$reference}. Inventory review: {$exception->getMessage()} Verification: {$internalNote}",
                    'changed_by' => $user->id,
                ]);
                Log::critical('Manually confirmed payment needs inventory review', ['order_id' => $locked->id, 'user_id' => $user->id]);
            }

            return ['order' => $locked->fresh(), 'history' => $history, 'inventoryReview' => $inventoryReview];
        });
    }
}
