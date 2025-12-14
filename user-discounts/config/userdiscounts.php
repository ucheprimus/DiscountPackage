<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Table Names
    |--------------------------------------------------------------------------
    */
    'tables' => [
        'discounts' => 'discounts',
        'user_discounts' => 'user_discounts',
        'discount_audits' => 'discount_audits',
    ],

    /*
    |--------------------------------------------------------------------------
    | User Model
    |--------------------------------------------------------------------------
    */
    'user_model' => App\Models\User::class,

    /*
    |--------------------------------------------------------------------------
    | Stacking Configuration
    |--------------------------------------------------------------------------
    |
    | This option controls how discounts are stacked when multiple apply.
    | Options: 'max_percentage', 'additive', 'highest_first'
    |
    */
    'stacking' => [
        'enabled' => true,
        'method' => 'max_percentage', // max_percentage, additive, highest_first
        'max_percentage' => 80, // Maximum total discount percentage
        'order_by' => 'stacking_order', // stacking_order, value_desc, value_asc
        'sort_direction' => 'asc', // asc or desc
    ],

    /*
    |--------------------------------------------------------------------------
    | Rounding Configuration
    |--------------------------------------------------------------------------
    |
    | Number of decimal places to round discount amounts
    |
    */
    'rounding' => [
        'precision' => 2,
        'mode' => PHP_ROUND_HALF_UP, // PHP_ROUND_HALF_UP, PHP_ROUND_HALF_DOWN, PHP_ROUND_HALF_EVEN, PHP_ROUND_HALF_ODD
    ],

    /*
    |--------------------------------------------------------------------------
    | Concurrency Safety
    |--------------------------------------------------------------------------
    */
    'concurrency' => [
        'enabled' => true,
        'lock_timeout' => 10, // seconds
    ],
];