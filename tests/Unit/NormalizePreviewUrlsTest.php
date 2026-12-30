<?php

namespace Tests\Unit;

use App\Support\NormalizePreviewUrls;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Tests\TestCase;

class NormalizePreviewUrlsTest extends TestCase
{
    public function test_livewire_payload_urls_are_relative_without_changing_snapshots_or_external_urls(): void
    {
        $snapshot = json_encode([
            'memo' => ['origin' => 'http://8000-preview.e2b.app/admin/login'],
            'checksum' => 'signed-checksum',
        ], JSON_THROW_ON_ERROR);
        $response = new JsonResponse([
            'components' => [[
                'snapshot' => $snapshot,
                'effects' => [
                    'redirect' => 'https://8000-preview.e2b.app/admin',
                    'externalRedirect' => 'https://chapa.co/checkout/example',
                    'html' => '<a href="http://8000-preview.e2b.app/admin">Admin</a>'
                        .'<div wire:snapshot="http://8000-preview.e2b.app/signed"></div>',
                    'nested' => ['snapshot' => 'http://8000-preview.e2b.app/do-not-change'],
                ],
            ]],
            'assets' => [
                'module' => '<link rel="modulepreload" href="http://8000-preview.e2b.app/livewire-test/js/app.js">',
            ],
        ]);

        $this->normalize($response);
        $payload = json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR);
        $effects = $payload['components'][0]['effects'];

        $this->assertSame($snapshot, $payload['components'][0]['snapshot']);
        $this->assertSame('/admin', $effects['redirect']);
        $this->assertSame('https://chapa.co/checkout/example', $effects['externalRedirect']);
        $this->assertStringContainsString('href="/admin"', $effects['html']);
        $this->assertStringContainsString('wire:snapshot="http://8000-preview.e2b.app/signed"', $effects['html']);
        $this->assertSame('http://8000-preview.e2b.app/do-not-change', $effects['nested']['snapshot']);
        $this->assertSame(
            '<link rel="modulepreload" href="/livewire-test/js/app.js">',
            $payload['assets']['module'],
        );
    }

    public function test_script_config_uses_relative_endpoints(): void
    {
        $response = new Response(
            '<script>window.livewireScriptConfig = '.json_encode([
                'csrf' => 'token',
                'uri' => 'http://8000-preview.e2b.app/livewire-test/update',
                'moduleUrl' => 'https://8000-preview.e2b.app/livewire-test',
            ], JSON_THROW_ON_ERROR).';</script>',
            200,
            ['Content-Type' => 'text/html'],
        );

        $this->normalize($response);
        preg_match('/window\.livewireScriptConfig\s*=\s*(\{.*?\});/s', $response->getContent(), $matches);
        $config = json_decode($matches[1] ?? '', true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame('/livewire-test/update', $config['uri']);
        $this->assertSame('/livewire-test', $config['moduleUrl']);
        $this->assertSame('token', $config['csrf']);
    }

    public function test_production_payloads_are_not_changed(): void
    {
        $response = new JsonResponse([
            'components' => [[
                'snapshot' => 'signed',
                'effects' => ['redirect' => 'http://shop.example/admin'],
            ]],
        ]);
        $original = $response->getContent();

        $this->normalize($response, 'production');

        $this->assertSame($original, $response->getContent());
    }

    private function normalize(SymfonyResponse $response, string $environment = 'local'): void
    {
        $this->app['env'] = $environment;
        $request = Request::create('http://8000-preview.e2b.app/livewire-test/update', 'POST', server: [
            'REMOTE_ADDR' => '127.0.0.1',
        ]);
        $request->headers->set('X-Livewire', '1');

        (new NormalizePreviewUrls($this->app))->handle(new RequestHandled($request, $response));
    }
}
