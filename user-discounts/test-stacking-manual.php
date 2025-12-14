<?php

require __DIR__ . '/vendor/autoload.php';

use Owner\UserDiscounts\Services\DiscountStackingCalculator;

echo "=== Manual Stacking Calculator Test ===\n\n";

// Create test scenarios
$testScenarios = [
    [
        'name' => 'Single 10% discount',
        'orderTotal' => 100.00,
        'discounts' => [
            ['type' => 'percentage', 'value' => 10.00, 'order' => 1],
        ],
    ],
    [
        'name' => '10% + 20% sequential',
        'orderTotal' => 100.00,
        'discounts' => [
            ['type' => 'percentage', 'value' => 10.00, 'order' => 1],
            ['type' => 'percentage', 'value' => 20.00, 'order' => 2],
        ],
    ],
    [
        'name' => '60% + 40% with 80% cap',
        'orderTotal' => 100.00,
        'discounts' => [
            ['type' => 'percentage', 'value' => 60.00, 'order' => 1],
            ['type' => 'percentage', 'value' => 40.00, 'order' => 2],
        ],
    ],
    [
        'name' => 'Mixed: 25% + $15 fixed',
        'orderTotal' => 100.00,
        'discounts' => [
            ['type' => 'percentage', 'value' => 25.00, 'order' => 1],
            ['type' => 'fixed', 'value' => 15.00, 'order' => 2],
        ],
    ],
    [
        'name' => 'Complex: 30% + $20 + 10%',
        'orderTotal' => 200.00,
        'discounts' => [
            ['type' => 'percentage', 'value' => 30.00, 'order' => 1],
            ['type' => 'fixed', 'value' => 20.00, 'order' => 2],
            ['type' => 'percentage', 'value' => 10.00, 'order' => 3],
        ],
    ],
];

// Mock Config service
class MockConfig
{
    protected static $data = [
        'user-discounts' => [
            'stacking' => [
                'enabled' => true,
                'max_percentage' => 80,
            ],
            'rounding' => [
                'precision' => 2,
                'mode' => PHP_ROUND_HALF_UP,
            ],
        ],
    ];
    
    public static function get($key, $default = null)
    {
        return self::$data[$key] ?? $default;
    }
}

// Replace Config facade with mock
$calculator = new DiscountStackingCalculator();

// Use reflection to inject mock config
$reflection = new ReflectionClass($calculator);
$configProperty = $reflection->getProperty('config');
$configProperty->setAccessible(true);
$configProperty->setValue($calculator, MockConfig::get('user-discounts'));

foreach ($testScenarios as $scenario) {
    echo "\n" . str_repeat("-", 60) . "\n";
    echo "Test: {$scenario['name']}\n";
    echo "Order Total: \${$scenario['orderTotal']}\n";
    
    // Prepare discounts array
    $discounts = [];
    foreach ($scenario['discounts'] as $index => $discount) {
        $discounts[] = [
            'discount' => [
                'id' => $index + 1,
                'type' => $discount['type'],
                'value' => $discount['value'],
                'stacking_order' => $discount['order'],
            ],
            'user_discount' => ['id' => $index + 1],
            'remaining_uses' => 5,
        ];
        
        if ($discount['type'] === 'percentage') {
            echo "  Discount " . ($index + 1) . ": {$discount['value']}%\n";
        } else {
            echo "  Discount " . ($index + 1) . ": \${$discount['value']} fixed\n";
        }
    }
    
    // Calculate
    $result = $calculator->calculateStackedDiscounts($discounts, $scenario['orderTotal']);
    
    echo "\nResult:\n";
    echo "  Total Discount: \${$result['total_discount']}\n";
    echo "  Final Total: \${$result['order_total_after']}\n";
    echo "  Percentage: {$result['percentage_discount']}%\n";
    
    if ($result['percentage_cap_applied'] ?? false) {
        echo "  ⚠️  Percentage cap ({$result['max_percentage_cap']}%) applied!\n";
    }
    
    // Show each applied discount
    if (!empty($result['applied_discounts'])) {
        echo "\n  Breakdown:\n";
        foreach ($result['applied_discounts'] as $index => $applied) {
            $type = $applied['discount']['type'];
            $value = $applied['discount']['value'];
            $amount = $applied['discount_amount'];
            
            if ($type === 'percentage') {
                echo "    Discount " . ($index + 1) . ": {$value}% = \${$amount}\n";
            } else {
                echo "    Discount " . ($index + 1) . ": \${$value} fixed = \${$amount}\n";
            }
        }
    }
}

echo "\n" . str_repeat("=", 60) . "\n";
echo "✅ All tests completed!\n";