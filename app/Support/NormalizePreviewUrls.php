<?php

namespace App\Support;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Symfony\Component\HttpFoundation\Response;

class NormalizePreviewUrls
{
    public function __construct(private readonly Application $app) {}

    public function handle(RequestHandled $event): void
    {
        $request = $event->request;
        $response = $event->response;

        if (! $this->app->environment('local')
            || ! in_array($request->server->get('REMOTE_ADDR'), ['127.0.0.1', '::1'], true)
            || ! method_exists($response, 'getContent')) {
            return;
        }

        $content = $response->getContent();
        $host = $request->getHttpHost();

        if (! is_string($content) || $host === '') {
            return;
        }

        $origins = ['http://'.$host, 'https://'.$host];
        $contentType = $response->headers->get('Content-Type', '');

        if ($request->hasHeader('X-Livewire') && str_contains($contentType, 'application/json')) {
            $this->normalizeLivewireJson($response, $content, $origins);

            return;
        }

        if (str_contains($contentType, 'text/html')) {
            $response->setContent($this->normalizeHtml($content, $origins));
        }
    }

    private function normalizeLivewireJson(Response $response, string $content, array $origins): void
    {
        $payload = json_decode($content, true);

        if (! is_array($payload)) {
            return;
        }

        if (isset($payload['components']) && is_array($payload['components'])) {
            foreach ($payload['components'] as &$component) {
                if (isset($component['effects']) && is_array($component['effects'])) {
                    $component['effects'] = $this->normalizeValue($component['effects'], $origins);
                }
            }
            unset($component);
        }

        if (isset($payload['assets']) && is_array($payload['assets'])) {
            $payload['assets'] = $this->normalizeValue($payload['assets'], $origins);
        }

        $response->setContent(json_encode($payload, JSON_THROW_ON_ERROR));
    }

    private function normalizeValue(mixed $value, array $origins): mixed
    {
        if (is_array($value)) {
            foreach ($value as $key => $item) {
                if ($key !== 'snapshot') {
                    $value[$key] = $this->normalizeValue($item, $origins);
                }
            }

            return $value;
        }

        if (! is_string($value)) {
            return $value;
        }

        return str_contains($value, '<')
            ? $this->normalizeHtml($value, $origins)
            : $this->normalizeUrl($value, $origins);
    }

    private function normalizeHtml(string $html, array $origins): string
    {
        $html = preg_replace_callback('/<[^>]*>/s', function (array $matches) use ($origins): string {
            $tag = $matches[0];

            // Livewire signs these attributes; changing even their origin invalidates them.
            if (preg_match('/\swire:(?:snapshot|effects)\s*=/i', $tag)) {
                return $tag;
            }

            return $this->normalizeText($tag, $origins);
        }, $html) ?? $html;

        return preg_replace_callback(
            '/(window\.livewireScriptConfig\s*=\s*)(\{.*?\});/s',
            function (array $matches) use ($origins): string {
                $config = json_decode($matches[2], true);
                if (! is_array($config)) {
                    return $matches[0];
                }

                foreach (['uri', 'moduleUrl'] as $key) {
                    if (isset($config[$key]) && is_string($config[$key])) {
                        $config[$key] = $this->normalizeUrl($config[$key], $origins);
                    }
                }

                return $matches[1].json_encode($config, JSON_THROW_ON_ERROR).';';
            },
            $html,
        ) ?? $html;
    }

    private function normalizeText(string $text, array $origins): string
    {
        foreach ($origins as $origin) {
            $escapedOrigin = str_replace('/', '\\/', $origin);

            $text = str_replace(
                [$origin.'/', $escapedOrigin.'\\/'],
                ['/', '\\/'],
                $text,
            );
        }

        return $text;
    }

    private function normalizeUrl(string $url, array $origins): string
    {
        foreach ($origins as $origin) {
            if ($url === $origin) {
                return '/';
            }

            if (str_starts_with($url, $origin.'/')) {
                return '/'.substr($url, strlen($origin) + 1);
            }
        }

        return $url;
    }
}
