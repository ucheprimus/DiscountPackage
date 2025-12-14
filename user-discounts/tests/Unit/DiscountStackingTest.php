<?php

namespace Owner\UserDiscounts\Tests\Unit;

use Owner\UserDiscounts\Tests\TestCase;
use Owner\UserDiscounts\Services\DiscountStackingCalculator;


class DiscountStackingTest extends TestCase
{
    protected $stackingCalculator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stackingCalculator = new DiscountStackingCalculator();
        
        // Set up config for testing
        config([
            'user-discounts' => [
                'stacking' => [
                    'enabled' => true,
                    'method' => 'max_percentage',
                    'max_percentage' => 80,
                    'order_by' => 'stacking_order',
                    'sort_direction' => 'asc',
                ],
                'rounding' => [
                    'precision' => 2,
                    'mode' => PHP_ROUND_HALF_UP,
                ],
            ],
        ]);
    }

    /** @test */
    public function it_calculates_basic_percentage_discount()
    {
        $eligibleDiscounts = [
            $this->createEligibleDiscount(1, 'percentage', 10.00, 1),
        ];

        $orderTotal = 100.00;
        $result = $this->stackingCalculator->calculateStackedDiscounts($eligibleDiscounts, $orderTotal);

        $this->assertEquals(10.00, $result['total_discount']);
        $this->assertEquals(90.00, $result['order_total_after']);
        $this->assertEquals(10.00, $result['percentage_discount']);
        $this->assertCount(1, $result['applied_discounts']);
    }

    /** @test */
    public function it_calculates_basic_fixed_discount()
    {
        $eligibleDiscounts = [
            $this->createEligibleDiscount(1, 'fixed', 15.00, 1),
        ];

        $orderTotal = 100.00;
        $result = $this->stackingCalculator->calculateStackedDiscounts($eligibleDiscounts, $orderTotal);

        $this->assertEquals(15.00, $result['total_discount']);
        $this->assertEquals(85.00, $result['order_total_after']);
        $this->assertEquals(15.00, $result['percentage_discount']);
        $this->assertCount(1, $result['applied_discounts']);
    }

    /** @test */
    public function it_stacks_multiple_percentage_discounts_sequentially()
    {
        $eligibleDiscounts = [
            $this->createEligibleDiscount(1, 'percentage', 10.00, 1),
            $this->createEligibleDiscount(2, 'percentage', 20.00, 2),
        ];

        $orderTotal = 100.00;
        $result = $this->stackingCalculator->calculateStackedDiscounts($eligibleDiscounts, $orderTotal);

        // 10% of 100 = 10, remaining 90
        // 20% of 90 = 18
        // Total = 28
        $this->assertEquals(28.00, $result['total_discount']);
        $this->assertEquals(72.00, $result['order_total_after']);
        $this->assertCount(2, $result['applied_discounts']);
    }

    /** @test */
    public function it_stacks_percentage_and_fixed_discounts()
    {
        $eligibleDiscounts = [
            $this->createEligibleDiscount(1, 'percentage', 10.00, 1),
            $this->createEligibleDiscount(2, 'fixed', 15.00, 2),
        ];

        $orderTotal = 100.00;
        $result = $this->stackingCalculator->calculateStackedDiscounts($eligibleDiscounts, $orderTotal);

        // 10% of 100 = 10, remaining 90
        // Fixed 15 (but max is remaining 90) = 15
        // Total = 25
        $this->assertEquals(25.00, $result['total_discount']);
        $this->assertEquals(75.00, $result['order_total_after']);
        $this->assertCount(2, $result['applied_discounts']);
    }

    /** @test */
    public function it_respects_percentage_cap_with_multiple_discounts()
    {
        $testCases = [
            [
                'discounts' => [
                    ['type' => 'percentage', 'value' => 60.00, 'order' => 1],
                    ['type' => 'percentage', 'value' => 30.00, 'order' => 2],
                ],
                'orderTotal' => 100.00,
                'expectedMaxDiscount' => 80.00, // 80% cap
                'description' => '60% + 30% should cap at 80%',
            ],
            [
                'discounts' => [
                    ['type' => 'percentage', 'value' => 40.00, 'order' => 1],
                    ['type' => 'percentage', 'value' => 30.00, 'order' => 2],
                ],
                'orderTotal' => 100.00,
                'expectedMaxDiscount' => 70.00, // No cap needed, 70% total
                'description' => '40% + 30% = 70%, within 80% cap',
            ],
            [
                'discounts' => [
                    ['type' => 'percentage', 'value' => 90.00, 'order' => 1],
                    ['type' => 'percentage', 'value' => 10.00, 'order' => 2],
                ],
                'orderTotal' => 100.00,
                'expectedMaxDiscount' => 80.00, // Cap at 80%
                'description' => '90% + 10% should cap at 80%',
            ],
        ];

        foreach ($testCases as $testCase) {
            $eligibleDiscounts = [];
            foreach ($testCase['discounts'] as $index => $discount) {
                $eligibleDiscounts[] = $this->createEligibleDiscount(
                    $index + 1,
                    $discount['type'],
                    $discount['value'],
                    $discount['order']
                );
            }

            $result = $this->stackingCalculator->calculateStackedDiscounts(
                $eligibleDiscounts,
                $testCase['orderTotal']
            );

            $this->assertLessThanOrEqual(
                $testCase['expectedMaxDiscount'],
                $result['total_discount'],
                $testCase['description']
            );
            
            // Also check percentage doesn't exceed cap
            $this->assertLessThanOrEqual(
                80.00,
                $result['percentage_discount'],
                "Percentage should not exceed 80% cap: {$testCase['description']}"
            );
        }
    }

    /** @test */
    public function it_applies_rounding_correctly()
    {
        // Test different rounding scenarios
        $testCases = [
            [
                'discount' => ['type' => 'percentage', 'value' => 33.333, 'order' => 1],
                'orderTotal' => 100.00,
                'expectedRounded' => 33.33, // Rounded to 2 decimal places
            ],
            [
                'discount' => ['type' => 'percentage', 'value' => 33.335, 'order' => 1],
                'orderTotal' => 100.00,
                'expectedRounded' => 33.34, // Rounded up (HALF_UP)
            ],
            [
                'discount' => ['type' => 'fixed', 'value' => 12.345, 'order' => 1],
                'orderTotal' => 100.00,
                'expectedRounded' => 12.35, // Rounded up
            ],
        ];

        foreach ($testCases as $testCase) {
            $eligibleDiscounts = [
                $this->createEligibleDiscount(
                    1,
                    $testCase['discount']['type'],
                    $testCase['discount']['value'],
                    $testCase['discount']['order']
                ),
            ];

            $result = $this->stackingCalculator->calculateStackedDiscounts(
                $eligibleDiscounts,
                $testCase['orderTotal']
            );

            $this->assertEquals(
                $testCase['expectedRounded'],
                $result['total_discount'],
                "Rounding test failed for {$testCase['discount']['type']} discount"
            );
        }
    }

    /** @test */
    public function it_respects_minimum_purchase_amount()
    {
        $eligibleDiscounts = [
            [
                'discount' => [
                    'id' => 1,
                    'type' => 'percentage',
                    'value' => 20.00,
                    'stacking_order' => 1,
                    'min_purchase_amount' => 50.00,
                ],
                'user_discount' => ['id' => 1],
                'remaining_uses' => 5,
            ],
        ];

        // Test below minimum
        $result1 = $this->stackingCalculator->calculateStackedDiscounts($eligibleDiscounts, 40.00);
        $this->assertEquals(0.00, $result1['total_discount']);
        $this->assertCount(0, $result1['applied_discounts']);

        // Test at minimum
        $result2 = $this->stackingCalculator->calculateStackedDiscounts($eligibleDiscounts, 50.00);
        $this->assertEquals(10.00, $result2['total_discount']); // 20% of 50
        $this->assertCount(1, $result2['applied_discounts']);

        // Test above minimum
        $result3 = $this->stackingCalculator->calculateStackedDiscounts($eligibleDiscounts, 100.00);
        $this->assertEquals(20.00, $result3['total_discount']); // 20% of 100
        $this->assertCount(1, $result3['applied_discounts']);
    }

    /** @test */
    public function it_stops_when_order_total_reaches_zero()
    {
        $eligibleDiscounts = [
            $this->createEligibleDiscount(1, 'percentage', 60.00, 1),
            $this->createEligibleDiscount(2, 'fixed', 50.00, 2),
            $this->createEligibleDiscount(3, 'percentage', 20.00, 3),
        ];

        $orderTotal = 100.00;
        $result = $this->stackingCalculator->calculateStackedDiscounts($eligibleDiscounts, $orderTotal);

        // 60% of 100 = 60, remaining 40
        // Fixed 50, but only 40 remains = 40
        // Total = 100, order is now 0, third discount shouldn't apply
        $this->assertEquals(100.00, $result['total_discount']);
        $this->assertEquals(0.00, $result['order_total_after']);
        $this->assertCount(2, $result['applied_discounts']); // Only first two should apply
    }

    /** @test */
    public function it_calculates_complex_stacking_scenario()
    {
        $eligibleDiscounts = [
            $this->createEligibleDiscount(1, 'percentage', 25.00, 1),
            $this->createEligibleDiscount(2, 'fixed', 10.00, 2),
            $this->createEligibleDiscount(3, 'percentage', 15.00, 3),
            $this->createEligibleDiscount(4, 'fixed', 5.00, 4),
        ];

        $orderTotal = 200.00;
        $result = $this->stackingCalculator->calculateStackedDiscounts($eligibleDiscounts, $orderTotal);

        // Verify calculation
        $this->assertLessThanOrEqual($orderTotal, $result['total_discount']);
        $this->assertGreaterThanOrEqual(0, $result['order_total_after']);
        $this->assertLessThanOrEqual(80.00, $result['percentage_discount']);
        
        // Debug output for manual verification
        echo "\nComplex stacking test result:\n";
        echo "Order total: $orderTotal\n";
        echo "Total discount: {$result['total_discount']}\n";
        echo "Final total: {$result['order_total_after']}\n";
        echo "Percentage discount: {$result['percentage_discount']}%\n";
        echo "Number of discounts applied: " . count($result['applied_discounts']) . "\n";
        
        foreach ($result['applied_discounts'] as $index => $applied) {
            echo "Discount {$index}: {$applied['discount']['type']} {$applied['discount']['value']} = {$applied['discount_amount']}\n";
        }
    }

    /** @test */
    public function it_handles_zero_order_total()
    {
        $eligibleDiscounts = [
            $this->createEligibleDiscount(1, 'percentage', 50.00, 1),
        ];

        $orderTotal = 0.00;
        $result = $this->stackingCalculator->calculateStackedDiscounts($eligibleDiscounts, $orderTotal);

        $this->assertEquals(0.00, $result['total_discount']);
        $this->assertEquals(0.00, $result['order_total_after']);
        $this->assertEquals(0.00, $result['percentage_discount']);
        $this->assertCount(0, $result['applied_discounts']);
    }

    /**
     * Helper method to create eligible discount array
     */
    private function createEligibleDiscount(int $id, string $type, float $value, int $stackingOrder = 1): array
    {
        return [
            'discount' => [
                'id' => $id,
                'type' => $type,
                'value' => $value,
                'stacking_order' => $stackingOrder,
            ],
            'user_discount' => ['id' => $id],
            'remaining_uses' => 5,
        ];
    }

    /** @test */
    public function it_provides_cap_application_flag()
    {
        // Test when cap is applied
        $eligibleDiscounts1 = [
            $this->createEligibleDiscount(1, 'percentage', 90.00, 1),
        ];

        $result1 = $this->stackingCalculator->calculateStackedDiscounts($eligibleDiscounts1, 100.00);
        $this->assertTrue($result1['percentage_cap_applied']);
        $this->assertEquals(80.00, $result1['max_percentage_cap']);

        // Test when cap is NOT applied
        $eligibleDiscounts2 = [
            $this->createEligibleDiscount(1, 'percentage', 70.00, 1),
        ];

        $result2 = $this->stackingCalculator->calculateStackedDiscounts($eligibleDiscounts2, 100.00);
        $this->assertFalse($result2['percentage_cap_applied']);
        $this->assertEquals(70.00, $result2['total_discount']);
    }
}