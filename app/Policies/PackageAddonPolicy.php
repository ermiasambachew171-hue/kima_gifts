<?php

namespace App\Policies;

use App\Models\PackageAddon;

class PackageAddonPolicy extends BasePolicy
{
    protected static string $model = PackageAddon::class;
}
