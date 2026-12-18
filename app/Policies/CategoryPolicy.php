<?php

namespace App\Policies;

use App\Models\Category;

class CategoryPolicy extends BasePolicy
{
    protected static string $model = Category::class;
}
