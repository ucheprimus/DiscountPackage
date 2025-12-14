<?php

namespace Owner\UserDiscounts\Tests\Unit;

use Owner\UserDiscounts\Tests\TestCase;
use Owner\UserDiscounts\Models\Discount;
use Owner\UserDiscounts\Models\UserDiscount;
use Owner\UserDiscounts\Services\DiscountService;
use Owner\UserDiscounts\Exceptions\GlobalUsageLimitReachedException;
use Owner\UserDiscounts\Exceptions\UserUsageLimitReachedException;
use Owner\UserDiscounts\Exceptions\DiscountNotActiveException;
use Owner\UserDiscounts\Exceptions\DiscountExpiredException;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class DiscountServiceUsageCapTest extends TestCase
{
    protected $discountService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->discountService = new DiscountService();
        
        // Clear any existing data to avoid conflicts
        DB::table('user_discounts')->delete();
        DB::table('discounts')->delete();
        DB::table('users')->delete();
    }

    /** @test */
    public function it_enforces_per_user_usage_cap()
    {
        $user = $this->createUser();
        
        $discount = Discount::create([
            'code' => 'LIMIT2',
            'name' => 'Limit 2 Uses',
            'type' => 'fixed',
            'value' => 5,
            'max_uses_per_user' => 2,
            'active' => true,
        ]);
        
        // Assign discount
        $userDiscount = $this->discountService->assign($user->id, $discount->id);
        
        // Use discount twice (should work)
        $result1 = $this->discountService->apply($user->id, $discount->id, 'TEST1', 'order', 1, 100.00);
        $this->assertEquals(5.00, $result1['discount_amount']);
        
        $result2 = $this->discountService->apply($user->id, $discount->id, 'TEST2', 'order', 2, 100.00);
        $this->assertEquals(5.00, $result2['discount_amount']);
        
        // Third use should fail
        $this->expectException(UserUsageLimitReachedException::class);
        $this->discountService->apply($user->id, $discount->id, 'TEST3', 'order', 3, 100.00);
    }

    /** @test */
    public function it_prevents_assignment_when_global_usage_cap_reached()
    {
        $user = $this->createUser();
        
        // Create discount with global USAGE limit already reached
        $discount = Discount::create([
            'code' => 'GLOBAL_CAP',
            'name' => 'Global Cap Test',
            'type' => 'percentage',
            'value' => 15.00,
            'max_uses_total' => 3, // Max 3 uses total
            'max_assignments_total' => 10, // Still has assignment capacity
            'max_uses_per_user' => 5,
            'active' => true,
        ]);
        $discount->update(['times_used_total' => 3]); // At limit

        // This should throw the exception when trying to ASSIGN
        $this->expectException(GlobalUsageLimitReachedException::class);
        $this->discountService->assign($user->id, $discount->id);
    }

    /** @test */
    public function it_enforces_global_usage_cap_on_apply()
    {
        $user1 = $this->createUser(['email' => 'user1_' . uniqid() . '@example.com']);
        $user2 = $this->createUser(['email' => 'user2_' . uniqid() . '@example.com']);
        
        // Create discount with limit of 2 uses
        $discount = Discount::create([
            'code' => 'GLOBAL_CAP_APPLY',
            'name' => 'Global Cap Apply Test',
            'type' => 'percentage',
            'value' => 15.00,
            'max_uses_total' => 2, // Max 2 uses total
            'max_assignments_total' => 10,
            'max_uses_per_user' => 5,
            'active' => true,
        ]);

        // Assign to both users
        $userDiscount1 = $this->discountService->assign($user1->id, $discount->id);
        $userDiscount2 = $this->discountService->assign($user2->id, $discount->id);
        
        // User1 uses the discount - should work (1st use)
        $result1 = $this->discountService->apply(
            $user1->id,
            $discount->id,
            'TXN-001',
            'order',
            1,
            100.00
        );
        $this->assertEquals(15.00, $result1['discount_amount']);
        
        // User2 uses the discount - should work (2nd use, now at limit)
        $result2 = $this->discountService->apply(
            $user2->id,
            $discount->id,
            'TXN-002',
            'order',
            2,
            100.00
        );
        $this->assertEquals(15.00, $result2['discount_amount']);
        
        // Now User1 tries to use it again - should fail (limit reached)
        $this->expectException(GlobalUsageLimitReachedException::class);
        
        $this->discountService->apply(
            $user1->id,
            $discount->id,
            'TXN-003',
            'order',
            3,
            100.00
        );
    }

    /** @test */
    public function it_allows_usage_within_limits()
    {
        $user = $this->createUser();
        
        // Create discount with limits
        $discount = Discount::create([
            'code' => 'WITHIN_LIMITS',
            'name' => 'Within Limits Test',
            'type' => 'percentage',
            'value' => 20.00,
            'max_uses_total' => 10,
            'max_assignments_total' => 50, // Plenty of assignment capacity
            'max_uses_per_user' => 3,
            'active' => true,
        ]);
        $discount->update(['times_used_total' => 5]); // Set after creation

        // Assign discount to user
        $userDiscount = $this->discountService->assign($user->id, $discount->id);
        
        // Refresh to get latest values
        $discount->refresh();

        $transactionId = 'TXN-' . uniqid();

        // Apply discount - should succeed
        $result = $this->discountService->apply(
            $user->id,
            $discount->id,
            $transactionId,
            'order',
            1,
            100.00
        );

        $this->assertEquals(20.00, $result['discount_amount']); // 20% of 100
        
        // Verify usage counts updated
        $userDiscount->refresh();
        $discount->refresh();
        
        // User's personal usage: was 0, now 1
        $this->assertEquals(1, $userDiscount->times_used);
        // Global usage: was 5, now 6
        $this->assertEquals(6, $discount->times_used_total);
    }

    /** @test */
    public function it_prevents_usage_on_expired_discount()
    {
        $user = $this->createUser();
        
        // Create expired discount
        $discount = Discount::create([
            'code' => 'EXPIRED_CAP',
            'name' => 'Expired Cap Test',
            'type' => 'percentage',
            'value' => 25.00,
            'max_uses_per_user' => 5,
            'active' => true,
            'expires_at' => Carbon::now()->subDay(),
        ]);

        $userDiscount = $this->discountService->assign($user->id, $discount->id);

        $transactionId = 'TXN-' . uniqid();

        $this->expectException(DiscountExpiredException::class);

        $this->discountService->apply(
            $user->id,
            $discount->id,
            $transactionId,
            'order',
            1,
            100.00
        );
    }

    /** @test */
    public function it_prevents_usage_on_inactive_discount()
    {
        $user = $this->createUser();
        
        // Create inactive discount
        $discount = Discount::create([
            'code' => 'INACTIVE_CAP',
            'name' => 'Inactive Cap Test',
            'type' => 'percentage',
            'value' => 30.00,
            'max_uses_per_user' => 5,
            'active' => false, // Inactive
        ]);

        $userDiscount = $this->discountService->assign($user->id, $discount->id);

        $transactionId = 'TXN-' . uniqid();

        $this->expectException(DiscountNotActiveException::class);

        $this->discountService->apply(
            $user->id,
            $discount->id,
            $transactionId,
            'order',
            1,
            100.00
        );
    }

    /** @test */
    public function it_enforces_usage_cap_through_multiple_applications()
    {
        $user = $this->createUser();
        
        // Create discount with small limit
        $discount = Discount::create([
            'code' => 'MULTI_CAP',
            'name' => 'Multi Cap Test',
            'type' => 'fixed',
            'value' => 10.00,
            'max_uses_per_user' => 2,
            'active' => true,
        ]);

        // Assign discount
        $userDiscount = $this->discountService->assign($user->id, $discount->id);

        // First application - should succeed
        $result1 = $this->discountService->apply(
            $user->id,
            $discount->id,
            'TXN-001',
            'order',
            1,
            50.00
        );
        $this->assertEquals(10.00, $result1['discount_amount']);

        // Second application - should succeed
        $result2 = $this->discountService->apply(
            $user->id,
            $discount->id,
            'TXN-002',
            'order',
            2,
            50.00
        );
        $this->assertEquals(10.00, $result2['discount_amount']);

        // Third application - should fail (limit reached)
        $this->expectException(UserUsageLimitReachedException::class);

        $this->discountService->apply(
            $user->id,
            $discount->id,
            'TXN-003',
            'order',
            3,
            50.00
        );
    }
}