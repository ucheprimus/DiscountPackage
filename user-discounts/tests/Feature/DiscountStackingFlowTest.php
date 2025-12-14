<?php

namespace Owner\UserDiscounts\Tests\Feature;


use Owner\UserDiscounts\Tests\TestCase;
use Owner\UserDiscounts\Models\Discount;
use Owner\UserDiscounts\Models\UserDiscount;
use Illuminate\Support\Facades\Event;
use Illuminate\Foundation\Testing\RefreshDatabase;

class DiscountStackingFlowTest extends TestCase
{
    use RefreshDatabase;

    /** @test */
    public function it_can_apply_stacked_discounts_with_correct_order()
    {
        Event::fake();
        
        $user = $this->createUser();
        
        // Create multiple discounts with different stacking orders
        $discount1 = Discount::create([
            'code' => 'FIXED10',
            'name' => '$10 Off',
            'type' => 'fixed',
            'value' => 10,
            'stacking_order' => 2,
            'active' => true,
        ]);
        
        $discount2 = Discount::create([
            'code' => 'PERCENT20',
            'name' => '20% Off',
            'type' => 'percentage',
            'value' => 20,
            'stacking_order' => 1, // Should apply first
            'active' => true,
        ]);
        
        $discount3 = Discount::create([
            'code' => 'FIXED5',
            'name' => '$5 Off',
            'type' => 'fixed',
            'value' => 5,
            'stacking_order' => 3,
            'active' => true,
        ]);
        
        // Assign all discounts to user
        $service = app(\Owner\UserDiscounts\Services\DiscountService::class);
        
        $service->assign($user->id, $discount1->id);
        $service->assign($user->id, $discount2->id);
        $service->assign($user->id, $discount3->id);
        
        // Apply stacked discounts
        $transactionId = 'ORD-' . uniqid();
        $discountIds = [$discount1->id, $discount2->id, $discount3->id];
        
        $result = $service->applyStackedDiscounts(
            $user->id,
            $discountIds,
            $transactionId,
            'order',
            1,
            100.00,
            []
        );
        
        // Verify stacking calculation
        // 1. 20% of 100 = 20 (discount2 applies first)
        // 2. $10 off remaining 80 = 10 (discount1 applies second)
        // 3. $5 off remaining 70 = 5 (discount3 applies third)
        // Total discount = 20 + 10 + 5 = 35
        
        $this->assertEquals(35.00, $result['total_discount']);
        $this->assertEquals(65.00, $result['final_total']);
        $this->assertCount(3, $result['applied_discounts']);
        
        // Verify discounts were applied in correct order
        $this->assertEquals($discount2->id, $result['applied_discounts'][0]['discount_id']); // 20% first
        $this->assertEquals($discount1->id, $result['applied_discounts'][1]['discount_id']); // $10 second
        $this->assertEquals($discount3->id, $result['applied_discounts'][2]['discount_id']); // $5 third
    }
    
    /** @test */
    public function it_enforces_percentage_cap_when_stacking()
    {
        config(['userdiscounts.stacking.max_percentage' => 50]);
        
        $user = $this->createUser();
        
        // Create multiple percentage discounts that would exceed cap
        $discount1 = Discount::create([
            'code' => 'PERCENT40',
            'name' => '40% Off',
            'type' => 'percentage',
            'value' => 40,
            'stacking_order' => 1,
            'active' => true,
        ]);
        
        $discount2 = Discount::create([
            'code' => 'PERCENT30',
            'name' => '30% Off',
            'type' => 'percentage',
            'value' => 30,
            'stacking_order' => 2,
            'active' => true,
        ]);
        
        // Assign discounts
        $service = app(\Owner\UserDiscounts\Services\DiscountService::class);
        $service->assign($user->id, $discount1->id);
        $service->assign($user->id, $discount2->id);
        
        // Apply stacked discounts
        $transactionId = 'ORD-' . uniqid();
        $discountIds = [$discount1->id, $discount2->id];
        
        $result = $service->applyStackedDiscounts(
            $user->id,
            $discountIds,
            $transactionId,
            'order',
            1,
            100.00
        );
        
        // With 50% cap, only $50 total discount should be applied
        // 40% of 100 = 40 (applies first)
        // 30% of remaining 60 = 18 (but capped at total 50%, so only $10 more allowed)
        $this->assertEquals(50.00, $result['total_discount']);
        $this->assertEquals(50.00, $result['final_total']);
        
        // Verify cap was respected in calculation breakdown
        $totalPercentage = 0;
        foreach ($result['applied_discounts'] as $applied) {
            if ($applied['type'] === 'percentage') {
                $totalPercentage += $applied['value'];
            }
        }
        // Adjusted percentages shouldn't exceed cap
        $this->assertLessThanOrEqual(50, $totalPercentage);
    }
    
    /** @test */
    public function it_excludes_ineligible_discounts_from_stacking()
    {
        $user = $this->createUser();
        
        // Create eligible discount
        $eligibleDiscount = Discount::create([
            'code' => 'GOOD',
            'name' => 'Good Discount',
            'type' => 'percentage',
            'value' => 10,
            'stacking_order' => 1,
            'active' => true,
        ]);
        
        // Create inactive discount
        $inactiveDiscount = Discount::create([
            'code' => 'BAD',
            'name' => 'Bad Discount',
            'type' => 'fixed',
            'value' => 5,
            'stacking_order' => 2,
            'active' => false, // Inactive
        ]);
        
        // Assign both
        $service = app(\Owner\UserDiscounts\Services\DiscountService::class);
        $service->assign($user->id, $eligibleDiscount->id);
        $service->assign($user->id, $inactiveDiscount->id);
        
        // Try to apply both
        $transactionId = 'ORD-' . uniqid();
        $discountIds = [$eligibleDiscount->id, $inactiveDiscount->id];
        
        $result = $service->applyStackedDiscounts(
            $user->id,
            $discountIds,
            $transactionId,
            'order',
            1,
            100.00
        );
        
        // Only eligible discount should be applied
        $this->assertCount(1, $result['applied_discounts']);
        $this->assertEquals($eligibleDiscount->id, $result['applied_discounts'][0]['discount_id']);
        $this->assertEquals(10.00, $result['total_discount']);
    }
    
    /** @test */
    public function it_handles_complex_stacking_scenario_with_mixed_types()
    {
        $user = $this->createUser();
        
        // Create a mix of discount types
        $discounts = [
            [
                'code' => 'EARLY10',
                'type' => 'percentage',
                'value' => 10,
                'stacking_order' => 1,
            ],
            [
                'code' => 'LOYALTY5',
                'type' => 'fixed',
                'value' => 5,
                'stacking_order' => 2,
            ],
            [
                'code' => 'BULK15',
                'type' => 'percentage',
                'value' => 15,
                'stacking_order' => 3,
            ],
            [
                'code' => 'FREESHIP',
                'type' => 'fixed',
                'value' => 8.50, // Shipping discount
                'stacking_order' => 4,
            ],
        ];
        
        $discountIds = [];
        foreach ($discounts as $discountData) {
            $discount = Discount::create(array_merge($discountData, [
                'name' => $discountData['code'],
                'active' => true,
                'max_uses_per_user' => 10,
            ]));
            
            $discountIds[] = $discount->id;
            app(\Owner\UserDiscounts\Services\DiscountService::class)
                ->assign($user->id, $discount->id);
        }
        
        // Apply all discounts to a $200 order
        $service = app(\Owner\UserDiscounts\Services\DiscountService::class);
        $transactionId = 'ORD-' . uniqid();
        
        $result = $service->applyStackedDiscounts(
            $user->id,
            $discountIds,
            $transactionId,
            'order',
            1,
            200.00
        );
        
        // Calculate expected:
        // 1. 10% of 200 = 20, remaining 180
        // 2. $5 off 180 = 5, remaining 175
        // 3. 15% of 175 = 26.25, remaining 148.75
        // 4. $8.50 off 148.75 = 8.50, final 140.25
        // Total discount = 20 + 5 + 26.25 + 8.50 = 59.75
        
        $this->assertEquals(59.75, $result['total_discount']);
        $this->assertEquals(140.25, $result['final_total']);
        $this->assertCount(4, $result['applied_discounts']);
        
        // Verify all discounts were recorded in audit
        foreach ($discountIds as $discountId) {
            $this->assertDatabaseHas('discount_audits', [
                'user_id' => $user->id,
                'discount_id' => $discountId,
                'action' => 'applied',
            ]);
        }
    }
}