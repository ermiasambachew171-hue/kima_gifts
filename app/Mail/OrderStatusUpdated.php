<?php

namespace App\Mail;

use App\Models\Order;
use App\Models\OrderStatusHistory;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OrderStatusUpdated extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly Order $order, public readonly OrderStatusHistory $history) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Kima order {$this->order->order_number}: {$this->order->status->label()}");
    }

    public function content(): Content
    {
        $this->order->loadMissing(['occasion', 'package', 'servicePackage', 'artist']);

        return new Content(view: 'emails.order-status-updated');
    }
}
