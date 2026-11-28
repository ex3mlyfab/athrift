<?php

return [
    'returns' => [
        'window_days' => (int) env('COMMERCE_RETURN_WINDOW_DAYS', 7),
    ],

    'delivery' => [
        'fee' => (float) env('COMMERCE_DELIVERY_FEE', 500),
    ],

    'reports' => [
        'slow_mover_days' => (int) env('COMMERCE_SLOW_MOVER_DAYS', 30),
        'low_stock_threshold' => (int) env('COMMERCE_LOW_STOCK_THRESHOLD', 5),
    ],
];
