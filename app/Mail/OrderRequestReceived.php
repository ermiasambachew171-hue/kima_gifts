<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OrderRequestReceived extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly Order $order) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Kima order request received: {$this->order->order_number}");
    }

    public function content(): Content
    {
        $this->order->loadMissing(['occasion', 'package', 'servicePackage', 'artist', 'items']);

        return new Content(view: 'emails.order-request-received');
    }
}
