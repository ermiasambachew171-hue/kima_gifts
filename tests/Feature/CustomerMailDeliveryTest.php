<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\User;
use App\Services\CustomerMailer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class CustomerMailDeliveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_messages_are_rendered_and_sent_through_the_configured_transport(): void
    {
        config()->set('mail.default', 'array');
        config()->set('mail.from.address', 'hello@example.com');
        config()->set('mail.from.name', 'Kima Gifts');
        config()->set('mail.contact.address', 'support@example.com');
        config()->set('auth.timebox_duration', 0);
        Mail::purge();

        $user = User::factory()->create([
            'name' => 'Aster Bekele',
            'email' => 'aster@example.com',
            'is_active' => true,
        ]);
        $order = $this->fixtureOrder([
            'order_number' => 'KG-MAIL-0001',
            'user_id' => $user->id,
            'buyer_name' => $user->name,
            'buyer_email' => $user->email,
        ]);
        $mailer = app(CustomerMailer::class);

        $this->assertTrue($mailer->welcome($user));
        $this->assertTrue($mailer->orderReceived($order));

        $order->forceFill([
            'payment_status' => PaymentStatus::Paid,
            'payment_gateway' => 'chapa',
            'payment_reference' => 'CHAPA-MAIL-1',
            'paid_at' => now(),
            'status' => OrderStatus::PaymentConfirmed,
        ])->save();
        $this->assertTrue($mailer->paymentConfirmed($order->fresh()));

        $order->forceFill(['status' => OrderStatus::OrderAccepted])->save();
        $history = $order->histories()->create([
            'status' => OrderStatus::OrderAccepted,
            'public_note' => 'We have accepted your order.',
        ]);
        $this->assertTrue($mailer->statusUpdated($order->fresh(), $history));
        $this->assertSame(Password::RESET_LINK_SENT, Password::sendResetLink([
            'email' => $user->email,
        ]));

        $transport = Mail::mailer('array')->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);
        $messages = $transport->messages()->map(
            fn ($message) => $message->getOriginalMessage(),
        )->values();

        $this->assertCount(5, $messages);
        $this->assertSame([
            'Welcome to Kima Gifts, Aster!',
            'Kima order request received: KG-MAIL-0001',
            'Kima payment confirmed: KG-MAIL-0001',
            'Kima order KG-MAIL-0001: Order Accepted',
            'Reset your Kima Gifts password',
        ], $messages->map(fn ($message) => $message->getSubject())->all());

        foreach ($messages as $message) {
            $this->assertSame('aster@example.com', $message->getTo()[0]->getAddress());
            $this->assertSame('hello@example.com', $message->getFrom()[0]->getAddress());
            $this->assertNotEmpty($message->getHtmlBody());
        }

        $html = $messages->map(fn ($message) => $message->getHtmlBody())->implode("\n");
        foreach ([
            'Welcome to Kima Gifts',
            'We received your order request',
            'Payment confirmed',
            'Order Accepted',
            'Reset your password',
            'CHAPA-MAIL-1',
        ] as $expected) {
            $this->assertStringContainsString($expected, $html);
        }
        $resetHtml = (string) $messages->last()->getHtmlBody();
        $this->assertSame(1, preg_match(
            '#href="([^"]*/reset-password/([a-f0-9]{64})\?email=aster%40example\.com)"#',
            html_entity_decode($resetHtml),
            $matches,
        ));
        $this->assertTrue(Password::tokenExists($user, $matches[2]));
        $this->assertStringContainsString(route('password.reset', ['token' => $matches[2]], false), $resetHtml);
        $this->assertNotNull($order->fresh()->payment_receipt_sent_at);
    }
}
