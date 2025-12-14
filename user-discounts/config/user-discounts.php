<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Stacking Order
    |--------------------------------------------------------------------------
    |
    | Define the order in which discounts are applied.
    | Available options: 'percentage', 'fixed'
    |
    */
    'stacking_order' => ['percentage', 'fixed'],

    /*
    |--------------------------------------------------------------------------
    | Maximum Percentage Cap
    |--------------------------------------------------------------------------
    |
    | Maximum total percentage discount allowed (0-100).
    | Prevents giving away 100% of order value.
    |
    */
    'max_percentage_cap' => 80,

    /*
    |--------------------------------------------------------------------------
    | Rounding Configuration
    |--------------------------------------------------------------------------
    |
    | precision: Number of decimal places
    | mode: PHP rounding mode constant
    |
    */
    'rounding' => [
        'precision' => 2,
        'mode' => PHP_ROUND_HALF_UP,
    ],

    /*
    |--------------------------------------------------------------------------
    | Discount Types
    |--------------------------------------------------------------------------
    |
    | Available discount types in the system.
    |
    */
    'types' => [
        'percentage' => 'Percentage',
        'fixed' => 'Fixed Amount',
    ],

    /*
    |--------------------------------------------------------------------------
    | Table Names
    |--------------------------------------------------------------------------
    |
    | Customize table names if needed.
    |
    */
    'tables' => [
        'discounts' => 'discounts',
        'user_discounts' => 'user_discounts',
        'discount_audits' => 'discount_audits',
    ],
];