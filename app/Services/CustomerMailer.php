<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Mail\OrderPaymentConfirmed;
use App\Mail\OrderRequestReceived;
use App\Mail\OrderStatusUpdated;
use App\Mail\WelcomeToKima;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class CustomerMailer
{
    public function welcome(User $user): bool
    {
        return $this->send($user->email, new WelcomeToKima($user), 'welcome', userId: $user->id);
    }

    public function orderReceived(Order $order): bool
    {
        return $this->send($order->buyer_email, new OrderRequestReceived($order), 'order_received', $order->id);
    }

    public function statusUpdated(Order $order, OrderStatusHistory $history): bool
    {
        if ($history->status === OrderStatus::PaymentConfirmed && $order->payment_status === PaymentStatus::Paid) {
            return $this->paymentConfirmed($order);
        }

        return $this->send($order->buyer_email, new OrderStatusUpdated($order, $history), 'order_status_updated', $order->id);
    }

    /** Send one detailed receipt after authoritative payment, never for an unpaid/demo order. */
    public function paymentConfirmed(Order $order): bool
    {
        if ($order->payment_status !== PaymentStatus::Paid || $order->payment_gateway === 'demo') {
            return false;
        }

        return DB::transaction(function () use ($order): bool {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            if ($locked->payment_status !== PaymentStatus::Paid || $locked->payment_gateway === 'demo') {
                return false;
            }
            if ($locked->payment_receipt_sent_at !== null) {
                return true;
            }

            $sent = $this->send(
                $locked->buyer_email,
                new OrderPaymentConfirmed($locked),
                'payment_confirmed',
                $locked->id,
            );
            if ($sent) {
                $locked->forceFill(['payment_receipt_sent_at' => now()])->save();
            }

            return $sent;
        });
    }

    private function send(string $recipient, Mailable $mailable, string $type, ?int $orderId = null, ?int $userId = null): bool
    {
        try {
            Mail::to($recipient)->send($mailable);

            return true;
        } catch (Throwable $exception) {
            // A mail transport outage must not undo registration, an order, a
            // verified payment, or an audited admin transition.
            Log::error('Customer email could not be sent', [
                'type' => $type,
                'order_id' => $orderId,
                'user_id' => $userId,
                'exception' => $exception->getMessage(),
            ]);

            return false;
        }
    }
}
