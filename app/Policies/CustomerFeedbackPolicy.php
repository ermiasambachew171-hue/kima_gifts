<?php

namespace App\Policies;

use App\Models\CustomerFeedback;

class CustomerFeedbackPolicy extends BasePolicy
{
    protected static string $model = CustomerFeedback::class;
}
