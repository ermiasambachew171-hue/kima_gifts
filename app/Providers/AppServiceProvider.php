<?php

namespace App\Providers;

use BezhanSalleh\FilamentShield\Facades\FilamentShield;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        FilamentShield::buildPermissionKeyUsing(
            fn (?string $affix, string $subject): ?string => $affix === null
                ? null
                : Str::snake($affix).'_'.Str::snake($subject),
        );
        FilamentShield::enforcePolicies();
        FilamentShield::prohibitDestructiveCommands($this->app->isProduction());
    }
}
