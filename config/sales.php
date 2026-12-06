<?php

return [
    'timezone' => 'Asia/Hebron',
    'cashier_discount_percent' => 10,
    'cash_rounding_enabled' => env('SALES_CASH_ROUNDING_ENABLED', true),
    'cash_rounding_limit_minor' => (int) env('SALES_CASH_ROUNDING_LIMIT_MINOR', 100),
    'currency' => '₪',
];
