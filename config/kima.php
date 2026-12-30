<?php

return [
    'currency' => [
        'default' => env('DEFAULT_CURRENCY', 'ETB'),
        'etb_per_usd' => (float) env('CURRENCY_ETB_PER_USD', 155),
        'allowed' => ['ETB', 'USD'],
    ],
    'delivery_fee' => [
        'ETB' => (float) env('DELIVERY_FEE_ETB', 100),
        'USD' => (float) env('DELIVERY_FEE_USD', 2),
    ],
    'proof' => [
        'image_max_bytes' => 8 * 1024 * 1024,
        'image_max_dimension' => 8000,
        'image_max_pixels' => 16000000,
        'video_max_bytes' => 80 * 1024 * 1024,
    ],
];
