<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ContactMessage extends Mailable
{
    use Queueable, SerializesModels;

    /** @param array{name: string, email: string, phone: string, subject: string, subjectLabel: string, order: string, message: string} $message */
    public function __construct(public readonly array $message) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Kima Care contact: '.$this->message['subjectLabel'],
            replyTo: [new Address($this->message['email'], $this->message['name'])],
        );
    }

    public function content(): Content
    {
        return new Content(view: 'emails.contact-message');
    }
}
