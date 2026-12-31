<?php

namespace Tests\Feature;

use App\Mail\WelcomeToKima;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_persists_the_modernized_form_and_authenticates_the_customer(): void
    {
        Mail::fake();
        $this->post('/register', [
            'name' => 'Aster Bekele',
            'email' => 'aster@example.com',
            'phone' => '+251 911 000 000',
            'country' => 'Ethiopia',
            'password' => 'thoughtful-pass',
            'password_confirmation' => 'thoughtful-pass',
        ])->assertRedirect(route('dashboard'));

        $user = User::query()->sole();
        $this->assertSame('Aster Bekele', $user->name);
        $this->assertSame('+251 911 000 000', $user->phone);
        $this->assertSame('Ethiopia', $user->country);
        $this->assertTrue($user->is_active);
        $this->assertAuthenticatedAs($user);
        Mail::assertSent(WelcomeToKima::class, function (WelcomeToKima $mail) use ($user): bool {
            $this->assertTrue($mail->hasTo($user->email));
            $this->assertSame('Welcome to Kima Gifts, Aster!', $mail->envelope()->subject);
            $html = $mail->render();
            $this->assertStringContainsString('Kima Gifts', $html);
            $this->assertStringContainsString('Aster Bekele', $html);
            $this->assertStringContainsString('no email-verification step is required', $html);

            return true;
        });
    }

    public function test_registration_returns_to_checkout_when_welcome_mail_fails(): void
    {
        Mail::shouldReceive('to')->once()->with('aster@example.com')->andThrow(new RuntimeException('SMTP unavailable'));
        Log::shouldReceive('error')->once()->with(
            'Customer email could not be sent',
            \Mockery::on(fn (array $context): bool => ($context['type'] ?? null) === 'welcome'
                && ($context['exception'] ?? null) === 'SMTP unavailable'),
        );

        $this->post('/register', [
            'name' => 'Aster Bekele',
            'email' => 'aster@example.com',
            'password' => 'thoughtful-pass',
            'password_confirmation' => 'thoughtful-pass',
            'redirect_to' => '/checkout',
        ])->assertRedirect('/checkout')
            ->assertSessionHas('success')
            ->assertSessionHas('warning', 'Your account was created, but the welcome email could not be sent. You can still order now.');

        $user = User::query()->sole();
        $this->assertAuthenticatedAs($user);
        $this->assertNull($user->email_verified_at);
    }

    public function test_registration_rejects_an_invalid_phone_before_creating_a_user(): void
    {
        $this->from('/register')->post('/register', [
            'name' => 'Aster Bekele',
            'email' => 'aster@example.com',
            'phone' => '123',
            'country' => 'Ethiopia',
            'password' => 'thoughtful-pass',
            'password_confirmation' => 'thoughtful-pass',
        ])->assertRedirect('/register')->assertSessionHasErrors('phone');

        $this->assertDatabaseCount('users', 0);
        $this->assertGuest();
    }

    public function test_logout_invalidates_the_customer_session(): void
    {
        $user = User::factory()->create(['is_active' => true]);

        $this->actingAs($user)->post('/logout')->assertRedirect(route('home'));

        $this->assertGuest();
        $this->get('/dashboard')->assertRedirect(route('login'));
    }

    public function test_customer_can_change_password_without_losing_the_current_session(): void
    {
        $user = User::factory()->create([
            'is_active' => true,
            'password' => Hash::make('old-password'),
            'remember_token' => 'old-remember-token',
        ]);

        $this->actingAs($user)->from('/dashboard')->put('/dashboard/password', [
            'current_password' => 'old-password',
            'password' => 'new-thoughtful-pass',
            'password_confirmation' => 'new-thoughtful-pass',
        ])->assertRedirect('/dashboard')->assertSessionHas(
            'success',
            'Password updated. Other devices have been signed out.',
        );

        $this->assertAuthenticatedAs($user);
        $this->assertTrue(Hash::check('new-thoughtful-pass', $user->fresh()->password));
        $this->assertFalse(Hash::check('old-password', $user->fresh()->password));
        $this->assertNotSame('old-remember-token', $user->fresh()->remember_token);
        $this->get('/dashboard')->assertOk();
    }

    public function test_password_change_rejects_an_incorrect_current_password(): void
    {
        $user = User::factory()->create([
            'is_active' => true,
            'password' => Hash::make('old-password'),
        ]);

        $this->actingAs($user)->from('/dashboard')->put('/dashboard/password', [
            'current_password' => 'wrong-password',
            'password' => 'new-thoughtful-pass',
            'password_confirmation' => 'new-thoughtful-pass',
        ])->assertRedirect('/dashboard')->assertSessionHasErrors('current_password');

        $this->assertAuthenticatedAs($user);
        $this->assertTrue(Hash::check('old-password', $user->fresh()->password));
    }

    public function test_password_change_rejects_reusing_the_current_password(): void
    {
        $user = User::factory()->create([
            'is_active' => true,
            'password' => Hash::make('old-password'),
        ]);

        $this->actingAs($user)->from('/dashboard')->put('/dashboard/password', [
            'current_password' => 'old-password',
            'password' => 'old-password',
            'password_confirmation' => 'old-password',
        ])->assertRedirect('/dashboard')->assertSessionHasErrors('password');

        $this->assertTrue(Hash::check('old-password', $user->fresh()->password));
    }
}
