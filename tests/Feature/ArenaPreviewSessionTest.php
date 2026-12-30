<?php

namespace Tests\Feature;

use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Cookie;
use Tests\TestCase;

class ArenaPreviewSessionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('preview.arena', false);
        config()->set('session.secure', false);
        config()->set('session.same_site', 'lax');
        config()->set('session.partitioned', false);
    }

    public function test_enabled_local_arena_preview_uses_embedded_session_cookies(): void
    {
        $this->app['env'] = 'local';
        config()->set('preview.arena', true);

        $response = $this->getAdminLogin();

        foreach (['XSRF-TOKEN', config('session.cookie')] as $name) {
            $cookie = $this->cookie($response, $name);
            $this->assertTrue($cookie->isSecure(), $name.' must be Secure');
            $this->assertSame('none', strtolower((string) $cookie->getSameSite()), $name.' must allow the embedded context');
            $this->assertTrue($cookie->isPartitioned(), $name.' must be partitioned');
        }
    }

    public function test_ordinary_local_preview_keeps_existing_cookie_settings(): void
    {
        $this->app['env'] = 'local';

        $response = $this->getAdminLogin();

        foreach (['XSRF-TOKEN', config('session.cookie')] as $name) {
            $cookie = $this->cookie($response, $name);
            $this->assertFalse($cookie->isSecure());
            $this->assertSame('lax', strtolower((string) $cookie->getSameSite()));
            $this->assertFalse($cookie->isPartitioned());
        }
    }

    public function test_production_never_enables_preview_cookies(): void
    {
        $this->app['env'] = 'production';
        config()->set('preview.arena', true);

        $response = $this->getAdminLogin('shop.example');

        foreach (['XSRF-TOKEN', config('session.cookie')] as $name) {
            $cookie = $this->cookie($response, $name);
            $this->assertFalse($cookie->isSecure());
            $this->assertSame('lax', strtolower((string) $cookie->getSameSite()));
            $this->assertFalse($cookie->isPartitioned());
        }
    }

    private function getAdminLogin(string $host = '8000-preview.e2b.app'): TestResponse
    {
        $response = $this->call('GET', 'http://'.$host.'/admin/login', server: [
            'REMOTE_ADDR' => '127.0.0.1',
        ]);
        $response->assertOk();

        return $response;
    }

    private function cookie(TestResponse $response, string $name): Cookie
    {
        foreach ($response->baseResponse->headers->getCookies() as $cookie) {
            if ($cookie->getName() === $name) {
                return $cookie;
            }
        }

        $this->fail('Cookie ['.$name.'] was not added to the response.');
    }
}
