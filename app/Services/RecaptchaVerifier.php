<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class RecaptchaVerifier
{
    public function enabled(): bool
    {
        return trim((string) config('services.recaptcha.secret_key')) !== '';
    }

    public function verify(Request $request, string $action): void
    {
        if (! $this->enabled()) {
            return;
        }

        $token = $request->input('recaptcha_token');
        if (! is_string($token) || trim($token) === '' || strlen($token) > 4096) {
            $this->reject($action, 'missing_token');
        }

        try {
            $response = Http::asForm()->acceptJson()
                ->timeout((int) config('services.recaptcha.timeout', 10))
                ->post((string) config('services.recaptcha.verify_url'), array_filter([
                    'secret' => (string) config('services.recaptcha.secret_key'),
                    'response' => $token,
                    'remoteip' => $request->ip(),
                ], fn (mixed $value): bool => is_string($value) && $value !== ''));
        } catch (Throwable $exception) {
            Log::warning('reCAPTCHA verification request failed', [
                'action' => $action,
                'exception' => $exception::class,
            ]);
            $this->reject($action, 'transport_error');
        }

        $body = $response->json();
        $score = is_array($body) && is_numeric($body['score'] ?? null) ? (float) $body['score'] : null;
        $hostname = is_array($body) && is_string($body['hostname'] ?? null) ? strtolower($body['hostname']) : '';
        $context = [
            'action' => $action,
            'http_status' => $response->status(),
            'score' => $score,
            'hostname' => $hostname,
        ];

        if (! $response->successful() || ! is_array($body) || ($body['success'] ?? null) !== true) {
            $context['error_codes'] = $this->errorCodes($body);
            Log::warning('reCAPTCHA token rejected', $context + ['reason' => 'invalid_token']);
            $this->reject($action, 'invalid_token', false);
        }
        if ($score === null || $score < 0 || $score > 1) {
            Log::warning('reCAPTCHA response rejected', $context + ['reason' => 'invalid_score']);
            $this->reject($action, 'invalid_score', false);
        }

        $configuredThreshold = config('services.recaptcha.score_threshold', 0.5);
        if (! is_numeric($configuredThreshold) || (float) $configuredThreshold < 0 || (float) $configuredThreshold > 1) {
            Log::error('reCAPTCHA score threshold is invalid', ['action' => $action]);
            $this->reject($action, 'invalid_configuration', false);
        }
        $threshold = (float) $configuredThreshold;
        if ($score < $threshold) {
            Log::warning('reCAPTCHA score below threshold', $context + [
                'reason' => 'low_score',
                'threshold' => $threshold,
            ]);
            $this->reject($action, 'low_score', false);
        }
        if (! is_string($body['action'] ?? null) || ! hash_equals($action, $body['action'])) {
            Log::warning('reCAPTCHA action mismatch', $context + ['reason' => 'action_mismatch']);
            $this->reject($action, 'action_mismatch', false);
        }
        if ($hostname === '' || ! in_array($hostname, $this->allowedHostnames(), true)) {
            Log::warning('reCAPTCHA hostname mismatch', $context + ['reason' => 'hostname_mismatch']);
            $this->reject($action, 'hostname_mismatch', false);
        }
    }

    /** @return array<int, string> */
    private function allowedHostnames(): array
    {
        $configured = config('services.recaptcha.allowed_hostnames', []);
        $hosts = is_array($configured) ? $configured : [];
        $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);
        if (is_string($appHost) && $appHost !== '') {
            $hosts[] = strtolower($appHost);
        }

        return array_values(array_unique(array_filter(array_map(
            fn (mixed $host): string => is_string($host) ? strtolower(trim($host)) : '',
            $hosts,
        ))));
    }

    /** @return array<int, string> */
    private function errorCodes(mixed $body): array
    {
        if (! is_array($body) || ! is_array($body['error-codes'] ?? null)) {
            return [];
        }

        return array_values(array_filter(array_map(
            fn (mixed $code): ?string => is_scalar($code) ? substr((string) $code, 0, 100) : null,
            $body['error-codes'],
        )));
    }

    private function reject(string $action, string $reason, bool $log = true): never
    {
        if ($log) {
            Log::warning('reCAPTCHA verification rejected', ['action' => $action, 'reason' => $reason]);
        }

        throw ValidationException::withMessages([
            'recaptcha_token' => 'We could not verify that this submission was safe. Please try again.',
        ]);
    }
}
