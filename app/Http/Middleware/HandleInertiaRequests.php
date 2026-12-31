<?php

namespace App\Http\Middleware;

use App\Models\SiteConfiguration;
use App\Support\StorefrontData;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        $recaptchaSiteKey = trim((string) config('services.recaptcha.site_key'));
        $recaptchaEnabled = $recaptchaSiteKey !== '' && trim((string) config('services.recaptcha.secret_key')) !== '';
        $siteConfiguration = SiteConfiguration::shared();

        return [
            ...parent::share($request),
            'recaptcha' => [
                'siteKey' => $recaptchaEnabled ? $recaptchaSiteKey : null,
            ],
            'appName' => $siteConfiguration['appTitle'],
            'siteConfiguration' => $siteConfiguration,
            // Kept separate from page props so curated pages can display a subset
            // while search, persisted bags, and fees still resolve every active record.
            'storefrontCatalog' => fn (): array => StorefrontData::activeCatalog(),
            'currency' => $request->session()->get('currency', 'ETB'),
            'auth' => [
                'user' => $request->user()?->only(['id', 'name', 'email', 'phone', 'country']),
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'warning' => fn () => $request->session()->get('warning'),
                'status' => fn () => $request->session()->get('status'),
                'clear_cart' => fn () => $request->session()->pull('kima_clear_cart', false),
                'clear_cart_order' => fn () => $request->session()->pull('kima_clear_cart_order'),
            ],
            'errors' => fn () => $request->session()->get('errors')?->getBag('default')->getMessages() ?? (object) [],
            'previewMode' => false,
        ];
    }
}
