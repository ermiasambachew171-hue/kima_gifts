<?php

namespace App\Policies;

use App\Models\Order;

class OrderPolicy extends BasePolicy
{
    protected static string $model = Order::class;
}
