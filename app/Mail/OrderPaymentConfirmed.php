<?php

namespace App\Mail;

use App\Models\Order;
use App\Support\StorefrontData;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OrderPaymentConfirmed extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly Order $order) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Kima payment confirmed: {$this->order->order_number}");
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.order-payment-confirmed',
            with: ['summary' => StorefrontData::paymentOrder($this->order)],
        );
    }
}
