<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_persists_the_modernized_form_and_authenticates_the_customer(): void
    {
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
}
