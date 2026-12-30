<?php

namespace App\Policies;

use App\Models\Product;

class ProductPolicy extends BasePolicy
{
    protected static string $model = Product::class;
}
