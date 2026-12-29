<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class WelcomeToKima extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly User $user) {}

    public function envelope(): Envelope
    {
        $firstName = str($this->user->name)->trim()->before(' ')->toString();

        return new Envelope(subject: 'Welcome to Kima Gifts'.($firstName !== '' ? ', '.$firstName : '').'!');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.welcome');
    }
}
