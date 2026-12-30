<?php

namespace App\Policies;

use App\Models\OrderStatusHistory;

class OrderStatusHistoryPolicy extends BasePolicy
{
    protected static string $model = OrderStatusHistory::class;

    protected static function subject(): string
    {
        return 'order';
    }
}
