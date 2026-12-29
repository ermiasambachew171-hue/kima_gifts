<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use App\Mail\ContactMessage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class RecaptchaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config()->set('app.url', 'https://store.example');
        config()->set('services.recaptcha.site_key', 'public-site-key');
        config()->set('services.recaptcha.secret_key', 'private-secret-key');
        config()->set('services.recaptcha.score_threshold', 0.5);
        config()->set('services.recaptcha.allowed_hostnames', ['store.example']);
        config()->set('services.recaptcha.verify_url', 'https://www.google.com/recaptcha/api/siteverify');
        Http::preventStrayRequests();
    }

    public function test_valid_contact_token_is_verified_with_the_secret_score_action_and_hostname(): void
    {
        Http::fake(['*' => Http::response($this->verification())]);

        $this->from('/contact')->post('/contact', $this->payload())
            ->assertRedirect('/contact')
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        Mail::assertSent(ContactMessage::class, 1);
        Http::assertSent(function ($request): bool {
            return $request->method() === 'POST'
                && $request->url() === 'https://www.google.com/recaptcha/api/siteverify'
                && $request['secret'] === 'private-secret-key'
                && $request['response'] === 'fresh-token'
                && $request['remoteip'] === '127.0.0.1';
        });
    }

    public function test_missing_token_fails_closed_before_contact_or_google_requests(): void
    {
        Http::fake();
        $payload = $this->payload();
        unset($payload['recaptcha_token']);

        $this->from('/contact')->post('/contact', $payload)
            ->assertRedirect('/contact')
            ->assertSessionHasErrors('recaptcha_token');

        Http::assertNothingSent();
        Mail::assertNothingSent();
    }

    public function test_low_score_is_rejected_even_when_the_token_is_otherwise_valid(): void
    {
        Http::fake(['*' => Http::response($this->verification(['score' => 0.49]))]);

        $this->from('/contact')->post('/contact', $this->payload())
            ->assertSessionHasErrors('recaptcha_token');

        Mail::assertNothingSent();
    }

    public function test_action_mismatch_rejects_a_token_replayed_from_another_form(): void
    {
        Http::fake(['*' => Http::response($this->verification(['action' => 'login']))]);

        $this->from('/contact')->post('/contact', $this->payload())
            ->assertSessionHasErrors('recaptcha_token');

        Mail::assertNothingSent();
    }

    public function test_hostname_mismatch_rejects_a_token_from_another_site(): void
    {
        Http::fake(['*' => Http::response($this->verification(['hostname' => 'attacker.example']))]);

        $this->from('/contact')->post('/contact', $this->payload())
            ->assertSessionHasErrors('recaptcha_token');

        Mail::assertNothingSent();
    }

    public function test_unsuccessful_google_response_and_transport_status_fail_closed(): void
    {
        foreach ([
            [['success' => false, 'error-codes' => ['invalid-input-response']], 200],
            [$this->verification(), 500],
        ] as [$body, $status]) {
            Http::fake(['*' => Http::response($body, $status)]);

            $this->from('/contact')->post('/contact', $this->payload())
                ->assertSessionHasErrors('recaptcha_token');
        }

        Mail::assertNothingSent();
    }

    public function test_invalid_threshold_configuration_fails_closed(): void
    {
        config()->set('services.recaptcha.score_threshold', 'not-a-number');
        Http::fake(['*' => Http::response($this->verification())]);

        $this->from('/contact')->post('/contact', $this->payload())
            ->assertSessionHasErrors('recaptcha_token');

        Mail::assertNothingSent();
    }

    public function test_verification_is_disabled_only_when_the_secret_is_absent(): void
    {
        config()->set('services.recaptcha.secret_key', '');
        Http::fake();
        $payload = $this->payload();
        unset($payload['recaptcha_token']);

        $this->from('/contact')->post('/contact', $payload)
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        Http::assertNothingSent();
        Mail::assertSent(ContactMessage::class, 1);
    }

    public function test_selected_routes_use_distinct_actions_and_only_the_site_key_is_shared(): void
    {
        $routes = [
            'checkout.store' => 'recaptcha:checkout',
            'payment.chapa.retry' => 'recaptcha:payment_retry',
            'contact.store' => 'recaptcha:contact',
            'login.store' => 'recaptcha:login',
            'register.store' => 'recaptcha:register',
            'password.email' => 'recaptcha:password_email',
            'password.update' => 'recaptcha:password_reset',
        ];
        foreach ($routes as $name => $middleware) {
            $route = app('router')->getRoutes()->getByName($name);
            $this->assertNotNull($route, $name);
            $this->assertContains($middleware, $route->gatherMiddleware(), $name);
        }

        $request = Request::create('/contact');
        $request->setLaravelSession(app('session')->driver());
        $shared = app(HandleInertiaRequests::class)->share($request);
        $this->assertSame(['siteKey' => 'public-site-key'], $shared['recaptcha']);
        $this->assertStringNotContainsString('private-secret-key', json_encode($shared['recaptcha']));
    }

    /** @return array<string, string> */
    private function payload(): array
    {
        return [
            'name' => 'Test Buyer',
            'email' => 'buyer@example.com',
            'phone' => '+251911000000',
            'subject' => 'order',
            'order' => 'KG-2026-0001',
            'message' => 'Please help me change the delivery window.',
            'website' => '',
            'recaptcha_token' => 'fresh-token',
        ];
    }

    /** @param array<string, mixed> $overrides
     *  @return array<string, mixed>
     */
    private function verification(array $overrides = []): array
    {
        return array_merge([
            'success' => true,
            'score' => 0.5,
            'action' => 'contact',
            'hostname' => 'store.example',
            'challenge_ts' => now()->toIso8601String(),
        ], $overrides);
    }
}
