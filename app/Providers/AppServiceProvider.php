<?php

namespace App\Providers;

use App\Support\NormalizePreviewUrls;
use App\Support\RootRelativeUrlGenerator;
use BezhanSalleh\FilamentShield\Facades\FilamentShield;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Livewire\Mechanisms\HandleRequests\EndpointResolver;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton('url', function ($app): RootRelativeUrlGenerator {
            $routes = $app['router']->getRoutes();
            $app->instance('routes', $routes);

            return new RootRelativeUrlGenerator(
                $routes,
                $app->rebinding('request', function ($app, $request): void {
                    $app['url']->setRequest($request);
                }),
                $app['config']['app.asset_url'],
            );
        });
    }

    public function boot(): void
    {
        config()->set('livewire.asset_url', config('livewire.asset_url') ?: EndpointResolver::scriptPath(
            minified: ! config('app.debug'),
        ));

        FilamentShield::buildPermissionKeyUsing(
            fn (?string $affix, string $subject): ?string => $affix === null
                ? null
                : Str::snake($affix).'_'.Str::snake($subject),
        );
        FilamentShield::enforcePolicies();
        FilamentShield::prohibitDestructiveCommands($this->app->isProduction());

        // Run after Livewire's RequestHandled listener has injected its script tag.
        $registerListener = function (): void {
            $this->app['events']->listen(RequestHandled::class, NormalizePreviewUrls::class);
        };

        if ($this->app->isBooted()) {
            $registerListener();
        } else {
            $this->app->booted($registerListener);
        }
    }
}
