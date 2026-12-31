<?php

namespace Tests\Feature;

use App\Mail\ContactMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ContactTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config()->set('mail.contact.address', 'support@example.com');
    }

    public function test_contact_form_validates_and_sends_a_real_message_with_customer_reply_to(): void
    {
        $this->from('/contact')->post('/contact', $this->payload())
            ->assertRedirect('/contact')
            ->assertSessionHas('success', 'Thank you. Your message has been sent to Kima Care.');

        Mail::assertSent(ContactMessage::class, function (ContactMessage $mail): bool {
            return $mail->hasTo('support@example.com')
                && $mail->hasReplyTo('buyer@example.com')
                && $mail->message['subjectLabel'] === 'An existing order'
                && $mail->message['order'] === 'KG-2026-0001'
                && $mail->message['message'] === 'Please help me change the delivery window.';
        });
        Mail::assertSentCount(1);
    }

    public function test_contact_form_rejects_invalid_fields_and_honeypot_without_sending(): void
    {
        foreach ([
            ['email' => 'not-an-email'],
            ['subject' => 'unapproved-subject'],
            ['phone' => 'not-a-phone'],
            ['message' => 'short'],
            ['website' => 'spam-bot.example'],
        ] as $override) {
            $this->from('/contact')->post('/contact', array_merge($this->payload(), $override))
                ->assertRedirect('/contact')
                ->assertSessionHasErrors();
        }

        Mail::assertNothingSent();
    }

    /** @return array<string, string> */
    private function payload(): array
    {
        return [
            'name' => 'Test Buyer',
            'email' => 'buyer@example.com',
            'phone' => '+251 911 000 000',
            'subject' => 'order',
            'order' => 'KG-2026-0001',
            'message' => 'Please help me change the delivery window.',
            'website' => '',
        ];
    }
}
