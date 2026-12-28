<?php

namespace App\Http\Middleware;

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
        return [
            ...parent::share($request),
            'appName' => config('app.name'),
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
                'clear_cart' => fn () => $request->session()->pull('kima_clear_cart', false),
            ],
            'errors' => fn () => $request->session()->get('errors')?->getBag('default')->getMessages() ?? (object) [],
            'previewMode' => false,
        ];
    }
}
