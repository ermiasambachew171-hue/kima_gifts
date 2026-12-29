<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use RuntimeException;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // PHP WASM cannot execute the broker's real microsecond sleep. Keep
        // production's timing protection, but disable that delay in this suite.
        config()->set('auth.timebox_duration', 0);
    }

    public function test_reset_request_sends_a_branded_expiring_link_to_the_customer(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'customer@example.com', 'name' => 'Aster Bekele']);

        $this->from('/forgot-password')->post('/forgot-password', ['email' => $user->email])
            ->assertRedirect('/forgot-password')
            ->assertSessionHas('status');

        Notification::assertSentTo($user, ResetPasswordNotification::class, function (ResetPasswordNotification $notification) use ($user): bool {
            $message = $notification->toMail($user);
            $this->assertSame('Reset your Kima Gifts password', $message->subject);
            $this->assertSame('emails.reset-password', $message->view);
            $url = $message->viewData['url'];
            $this->assertStringContainsString('/reset-password/'.$notification->token, $url);
            $this->assertStringContainsString('email='.urlencode($user->email), $url);
            $html = $message->render();
            $this->assertStringContainsString('Kima Gifts', $html);
            $this->assertStringContainsString('Aster Bekele', $html);
            $this->assertStringContainsString('60 minutes', $html);

            return true;
        });
    }

    public function test_unknown_email_gets_the_same_response_without_a_notification(): void
    {
        Notification::fake();

        $this->from('/forgot-password')->post('/forgot-password', ['email' => 'missing@example.com'])
            ->assertRedirect('/forgot-password')
            ->assertSessionHas('status')
            ->assertSessionHasNoErrors();

        Notification::assertNothingSent();
    }

    public function test_valid_token_replaces_the_password_and_returns_to_login(): void
    {
        $user = User::factory()->create([
            'email' => 'customer@example.com',
            'password' => Hash::make('old-password'),
        ]);
        $token = Password::createToken($user);

        $this->get('/reset-password/'.$token.'?email='.urlencode($user->email))
            ->assertOk();
        $this->post('/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'new-thoughtful-pass',
            'password_confirmation' => 'new-thoughtful-pass',
        ])->assertRedirect(route('login'))->assertSessionHas('status');

        $this->assertTrue(Hash::check('new-thoughtful-pass', $user->fresh()->password));
        $this->assertFalse(Hash::check('old-password', $user->fresh()->password));
        $this->assertGuest();
    }

    public function test_invalid_token_does_not_change_the_password(): void
    {
        $user = User::factory()->create([
            'email' => 'customer@example.com',
            'password' => Hash::make('old-password'),
        ]);

        $this->from('/reset-password/invalid')->post('/reset-password', [
            'token' => 'invalid',
            'email' => $user->email,
            'password' => 'new-thoughtful-pass',
            'password_confirmation' => 'new-thoughtful-pass',
        ])->assertRedirect('/reset-password/invalid')->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('old-password', $user->fresh()->password));
    }

    public function test_mail_transport_failure_is_handled_without_exposing_a_server_error(): void
    {
        $user = User::factory()->create(['email' => 'customer@example.com']);
        Password::shouldReceive('sendResetLink')->once()->andThrow(new RuntimeException('SMTP unavailable'));

        $this->from('/forgot-password')->post('/forgot-password', ['email' => $user->email])
            ->assertRedirect('/forgot-password')
            ->assertSessionHas('error', 'The reset email could not be sent. Please try again shortly.');
    }
}
