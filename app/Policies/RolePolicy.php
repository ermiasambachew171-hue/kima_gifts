<?php

namespace App\Policies;

use Spatie\Permission\Models\Role;

class RolePolicy extends BasePolicy
{
    protected static string $model = Role::class;
}
