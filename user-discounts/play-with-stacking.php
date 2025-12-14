<?php

require __DIR__ . '/vendor/autoload.php';

use Owner\UserDiscounts\Services\DiscountStackingCalculator;

// Create calculator with manual config (no Laravel helpers)
$calculator = new DiscountStackingCalculator();

// Manually set config using Config facade if available, or use array
if (class_exists('Illuminate\Support\Facades\Config')) {
    Illuminate\Support\Facades\Config::set([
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
    ]);
}

echo "=== Discount Stacking Calculator Playground ===\n\n";

// Sample scenarios to try
$sampleScenarios = [
    '1' => [
        'orderTotal' => 100.00,
        'discounts' => [
            ['type' => 'percentage', 'value' => 10, 'order' => 1],
            ['type' => 'percentage', 'value' => 20, 'order' => 2],
        ],
        'description' => '10% + 20% (should give 28 total discount)',
    ],
    '2' => [
        'orderTotal' => 200.00,
        'discounts' => [
            ['type' => 'percentage', 'value' => 50, 'order' => 1],
            ['type' => 'fixed', 'value' => 30, 'order' => 2],
        ],
        'description' => '50% + $30 fixed',
    ],
    '3' => [
        'orderTotal' => 100.00,
        'discounts' => [
            ['type' => 'percentage', 'value' => 60, 'order' => 1],
            ['type' => 'percentage', 'value' => 40, 'order' => 2],
        ],
        'description' => '60% + 40% (should cap at 80%)',
    ],
];

echo "Sample scenarios:\n";
foreach ($sampleScenarios as $key => $scenario) {
    echo "[{$key}] {$scenario['description']}\n";
}
echo "[c] Custom scenario\n";
echo "[q] Quit\n\n";

while (true) {
    echo "Choose option: ";
    $choice = trim(fgets(STDIN));
    
    if (strtolower($choice) === 'q') {
        break;
    }
    
    if ($choice === 'c') {
        echo "Enter order total: ";
        $orderTotal = trim(fgets(STDIN));
        
        if (!is_numeric($orderTotal)) {
            echo "Invalid number!\n";
            continue;
        }
        
        $orderTotal = (float) $orderTotal;
        $discounts = [];
        $discountCount = 1;
        
        while (true) {
            echo "\nDiscount #{$discountCount}\n";
            echo "Type (percentage/fixed or 'done'): ";
            $type = trim(fgets(STDIN));
            
            if (strtolower($type) === 'done') {
                break;
            }
            
            if (!in_array($type, ['percentage', 'fixed'])) {
                echo "Invalid type! Use 'percentage' or 'fixed'\n";
                continue;
            }
            
            echo "Value: ";
            $value = trim(fgets(STDIN));
            
            if (!is_numeric($value)) {
                echo "Invalid number!\n";
                continue;
            }
            
            echo "Stacking order (default {$discountCount}): ";
            $order = trim(fgets(STDIN));
            $order = is_numeric($order) ? (int) $order : $discountCount;
            
            $discounts[] = [
                'discount' => [
                    'id' => $discountCount,
                    'type' => $type,
                    'value' => (float) $value,
                    'stacking_order' => $order,
                ],
                'user_discount' => ['id' => $discountCount],
                'remaining_uses' => 5,
            ];
            
            $discountCount++;
        }
    } elseif (isset($sampleScenarios[$choice])) {
        $scenario = $sampleScenarios[$choice];
        $orderTotal = $scenario['orderTotal'];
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
        }
        
        echo "\nRunning: {$scenario['description']}\n";
    } else {
        echo "Invalid choice!\n";
        continue;
    }
    
    if (empty($discounts)) {
        echo "No discounts to calculate!\n";
        continue;
    }
    
    echo "\n=== CALCULATION RESULT ===\n";
    
    try {
        // Use reflection to manually set config if Config facade not available
        $configProperty = new ReflectionProperty($calculator, 'config');
        $configProperty->setAccessible(true);
        $configProperty->setValue($calculator, [
            'stacking' => [
                'enabled' => true,
                'max_percentage' => 80,
            ],
            'rounding' => [
                'precision' => 2,
                'mode' => PHP_ROUND_HALF_UP,
            ],
        ]);
        
        $result = $calculator->calculateStackedDiscounts($discounts, $orderTotal);
        
        echo "Order Total: $" . number_format($orderTotal, 2) . "\n";
        echo "Total Discount: $" . number_format($result['total_discount'], 2) . "\n";
        echo "Final Total: $" . number_format($result['order_total_after'], 2) . "\n";
        echo "Percentage Discount: " . number_format($result['percentage_discount'], 2) . "%\n";
        echo "Max Percentage Cap: " . ($result['max_percentage_cap'] ?? 80) . "%\n";
        echo "Cap Applied: " . (($result['percentage_cap_applied'] ?? false) ? 'Yes' : 'No') . "\n\n";
        
        if (!empty($result['applied_discounts'])) {
            echo "Applied Discounts:\n";
            foreach ($result['applied_discounts'] as $index => $applied) {
                $type = $applied['discount']['type'];
                $value = $applied['discount']['value'];
                $amount = $applied['discount_amount'];
                
                if ($type === 'percentage') {
                    echo "  " . ($index + 1) . ". {$type} {$value}% = \${$amount}\n";
                } else {
                    echo "  " . ($index + 1) . ". {$type} \${$value} = \${$amount}\n";
                }
            }
        } else {
            echo "No discounts applied.\n";
        }
    } catch (Exception $e) {
        echo "Error: " . $e->getMessage() . "\n";
    }
    
    echo "\n" . str_repeat("=", 50) . "\n\n";
}

echo "Goodbye!\n";