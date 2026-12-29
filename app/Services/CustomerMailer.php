<?php

namespace App\Services;

use App\Mail\OrderRequestReceived;
use App\Mail\OrderStatusUpdated;
use App\Mail\WelcomeToKima;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\User;
use Illuminate\Mail\Mailable;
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
        return $this->send($order->buyer_email, new OrderStatusUpdated($order, $history), 'order_status_updated', $order->id);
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
