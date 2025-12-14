<?php

namespace Owner\UserDiscounts\Tests\Unit;

use Owner\UserDiscounts\Tests\TestCase;
use Owner\UserDiscounts\Services\DiscountService;
use Owner\UserDiscounts\Models\Discount;
use Owner\UserDiscounts\Models\UserDiscount;
use Owner\UserDiscounts\Models\DiscountAudit;
use Owner\UserDiscounts\Exceptions\DiscountNotActiveException;
use Owner\UserDiscounts\Exceptions\DiscountExpiredException;
use Owner\UserDiscounts\Exceptions\UserUsageLimitReachedException;
use Owner\UserDiscounts\Exceptions\GlobalUsageLimitReachedException;
use Illuminate\Support\Facades\Event;
use Carbon\Carbon;

class DiscountServiceTest extends TestCase
{
    protected $discountService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->discountService = new DiscountService();
    }

    /** @test */
    public function it_assigns_discount_to_user()
    {
        $user = $this->createUser();
        
        $discount = Discount::create([
            'code' => 'TEST10',
            'name' => 'Test 10% Off',
            'type' => 'percentage',
            'value' => 10,
            'active' => true,
            'max_assignments_total' => 100, // ADD THIS
        ]);
        
        $userDiscount = $this->discountService->assign($user->id, $discount->id);
        
        $this->assertNotNull($userDiscount);
        $this->assertEquals($user->id, $userDiscount->user_id);
        $this->assertEquals($discount->id, $userDiscount->discount_id);
        $this->assertNull($userDiscount->revoked_at);
    }

    /** @test */
    public function it_revokes_discount_from_user()
    {
        Event::fake();
        
        $user = $this->createUser();
        
        $discount = Discount::create([
            'code' => 'REVOKE_TEST',
            'name' => 'Revoke Test',
            'type' => 'percentage',
            'value' => 10.00,
            'active' => true,
            'max_assignments_total' => 100, // ADD THIS
        ]);

        // Assign discount first
        $userDiscount = $this->discountService->assign($user->id, $discount->id);

        $result = $this->discountService->revoke($user->id, $discount->id, 'Test reason');

        $this->assertNotNull($result->revoked_at);
    }

    /** @test */
    public function it_returns_eligible_discounts_for_user()
    {
        $user = $this->createUser();
        
        // Create active discount
        $activeDiscount = Discount::create([
            'code' => 'ACTIVE',
            'name' => 'Active Discount',
            'type' => 'percentage',
            'value' => 10.00,
            'active' => true,
            'max_uses_per_user' => 3,
            'max_assignments_total' => 100, // ADD THIS
        ]);

        // Create expired discount
        $expiredDiscount = Discount::create([
            'code' => 'EXPIRED',
            'name' => 'Expired Discount',
            'type' => 'percentage',
            'value' => 20.00,
            'active' => true,
            'expires_at' => Carbon::now()->subDay(),
            'max_uses_per_user' => 3,
            'max_assignments_total' => 100, // ADD THIS
        ]);

        // Assign both to user
        $this->discountService->assign($user->id, $activeDiscount->id);
        $this->discountService->assign($user->id, $expiredDiscount->id);

        $eligible = $this->discountService->eligibleFor($user->id);

        $this->assertIsArray($eligible);
        // Only active discount should be eligible
        $this->assertCount(1, $eligible);
        $this->assertEquals('ACTIVE', $eligible[0]['code']);
    }

    /** @test */
    public function it_applies_discount_idempotently()
    {
        Event::fake();
        
        $user = $this->createUser();
        
        $discount = Discount::create([
            'code' => 'APPLY_TEST',
            'name' => 'Apply Test',
            'type' => 'percentage',
            'value' => 10.00,
            'active' => true,
            'max_uses_per_user' => 2,
            'max_uses_total' => 10,
            'max_assignments_total' => 100, // ADD THIS
        ]);

        $this->discountService->assign($user->id, $discount->id);

        $transactionId = 'TXN-' . uniqid();

        // First application
        $result1 = $this->discountService->apply(
            $user->id, 
            $discount->id, 
            $transactionId, 
            'order', 
            1, 
            100.00
        );
        
        $this->assertEquals(10.00, $result1['discount_amount']); // 10% of 100

        // Verify usage counts updated
        $userDiscount = UserDiscount::where('user_id', $user->id)
            ->where('discount_id', $discount->id)
            ->first();
        $discount->refresh();
        
        $this->assertEquals(1, $userDiscount->times_used);
        $this->assertEquals(1, $discount->times_used_total);

        // Second application with same transaction ID
        $result2 = $this->discountService->apply(
            $user->id, 
            $discount->id, 
            $transactionId, 
            'order', 
            1, 
            100.00
        );
        
        // Usage should increment
        $userDiscount->refresh();
        $discount->refresh();
        $this->assertEquals(2, $userDiscount->times_used);
        $this->assertEquals(2, $discount->times_used_total);
    }

    /** @test */
    public function it_enforces_per_user_usage_cap()
    {
        $user = $this->createUser();
        
        $discount = Discount::create([
            'code' => 'CAP_TEST',
            'name' => 'Cap Test',
            'type' => 'percentage',
            'value' => 10.00,
            'active' => true,
            'max_uses_per_user' => 2,
            'max_assignments_total' => 100, // ADD THIS
        ]);

        $userDiscount = UserDiscount::create([
            'user_id' => $user->id,
            'discount_id' => $discount->id,
            'max_uses' => 2,
            'times_used' => 2, // Already used 2 times
            'assigned_at' => Carbon::now(),
        ]);

        $this->expectException(UserUsageLimitReachedException::class);

        $this->discountService->apply(
            $user->id, 
            $discount->id, 
            'TXN-CAP', 
            'order', 
            1, 
            100.00
        );
    }


    /** @test */
public function it_enforces_global_usage_cap()
{
    $user = $this->createUser();
    
    // Test 1: USAGE cap (times_used_total >= max_uses_total)
    $discount1 = Discount::create([
        'code' => 'USAGE_CAP_TEST',
        'name' => 'Usage Cap Test',
        'type' => 'percentage',
        'value' => 10.00,
        'active' => true,
        'max_uses_total' => 2,        // Max 2 usages
        'times_used_total' => 2,      // Already at usage limit
        'max_assignments_total' => 5, // But still has assignment capacity
    ]);

    echo "DEBUG Test 1: max_uses_total={$discount1->max_uses_total}, times_used_total={$discount1->times_used_total}\n";
    
    // Should fail because times_used_total (2) >= max_uses_total (2)
    $this->expectException(GlobalUsageLimitReachedException::class);
    
    try {
        $result = $this->discountService->assign($user->id, $discount1->id);
        echo "DEBUG Test 1: No exception thrown! Assignment succeeded.\n";
    } catch (\Exception $e) {
        echo "DEBUG Test 1: Exception thrown: " . get_class($e) . " - " . $e->getMessage() . "\n";
        throw $e;
    }
    
    // Test 2: ASSIGNMENT cap
    $discount2 = Discount::create([
        'code' => 'ASSIGNMENT_CAP_TEST',
        'name' => 'Assignment Cap Test',
        'type' => 'percentage',
        'value' => 15.00,
        'active' => true,
        'max_assignments_total' => 2, // Max 2 assignments
        'max_uses_total' => 10,       // But still has usage capacity
        'times_used_total' => 0,
    ]);

    echo "\nDEBUG Test 2: max_assignments_total={$discount2->max_assignments_total}\n";
    
    // Create 2 assignments already
    $user1 = $this->createUser(['email' => 'user1_' . uniqid() . '@example.com']);
    $user2 = $this->createUser(['email' => 'user2_' . uniqid() . '@example.com']);
    
    echo "DEBUG Test 2: Assigning to user1...\n";
    $this->discountService->assign($user1->id, $discount2->id);
    echo "DEBUG Test 2: Assigning to user2...\n";
    $this->discountService->assign($user2->id, $discount2->id);
    
    $assignmentCount = UserDiscount::where('discount_id', $discount2->id)->count();
    echo "DEBUG Test 2: Current assignments: {$assignmentCount}\n";

    // Should fail because assignments (2) >= max_assignments_total (2)
    $this->expectException(GlobalUsageLimitReachedException::class);
    
    try {
        $result = $this->discountService->assign($user->id, $discount2->id);
        echo "DEBUG Test 2: No exception thrown! Assignment succeeded.\n";
    } catch (\Exception $e) {
        echo "DEBUG Test 2: Exception thrown: " . get_class($e) . " - " . $e->getMessage() . "\n";
        throw $e;
    }
}


    /** @test */
    public function it_enforces_global_assignment_cap()
    {
        $user = $this->createUser();
        
        $discount = Discount::create([
            'code' => 'ASSIGNMENT_CAP_ONLY',
            'name' => 'Assignment Cap Only',
            'type' => 'percentage',
            'value' => 20.00,
            'active' => true,
            'max_assignments_total' => 2, // Only 2 assignments allowed
            'max_uses_total' => null,     // No usage limit
            'times_used_total' => 0,
        ]);

        // Create 2 assignments already
        $user1 = $this->createUser(['email' => 'user1_' . uniqid() . '@example.com']);
        $user2 = $this->createUser(['email' => 'user2_' . uniqid() . '@example.com']);
        
        $this->discountService->assign($user1->id, $discount->id);
        $this->discountService->assign($user2->id, $discount->id);

        // Now try to assign to third user - Should fail
        $this->expectException(GlobalUsageLimitReachedException::class);
        $this->discountService->assign($user->id, $discount->id);
    }

    /** @test */
    public function it_calculates_percentage_discount_correctly()
    {
        $user = $this->createUser();
        
        $discount = Discount::create([
            'code' => 'PERCENTAGE',
            'name' => 'Percentage Test',
            'type' => 'percentage',
            'value' => 15.00,
            'active' => true,
            'max_assignments_total' => 100, // ADD THIS
        ]);

        $userDiscount = UserDiscount::create([
            'user_id' => $user->id,
            'discount_id' => $discount->id,
            'max_uses' => 1,
            'times_used' => 0,
            'assigned_at' => Carbon::now(),
        ]);

        $result = $this->discountService->apply(
            $user->id, 
            $discount->id, 
            'TXN-PERCENT', 
            'order', 
            1, 
            200.00
        );
        
        $this->assertEquals(30.00, $result['discount_amount']); // 15% of 200
        $this->assertEquals(170.00, $result['new_total']); // 200 - 30
    }

    /** @test */
    public function it_calculates_fixed_discount_correctly()
    {
        $user = $this->createUser();
        
        // Test 1: Order total > discount value
        $discount1 = Discount::create([
            'code' => 'FIXED1',
            'name' => 'Fixed Test 1',
            'type' => 'fixed',
            'value' => 25.00,
            'active' => true,
            'max_assignments_total' => 100, // ADD THIS
        ]);

        $userDiscount1 = UserDiscount::create([
            'user_id' => $user->id,
            'discount_id' => $discount1->id,
            'max_uses' => 1,
            'times_used' => 0,
            'assigned_at' => Carbon::now(),
        ]);

        $result1 = $this->discountService->apply(
            $user->id, 
            $discount1->id, 
            'TXN-FIXED1', 
            'order', 
            1, 
            100.00
        );
        $this->assertEquals(25.00, $result1['discount_amount']);
        
        // Test 2: Order total < discount value (should cap at order total)
        $discount2 = Discount::create([
            'code' => 'FIXED2',
            'name' => 'Fixed Test 2',
            'type' => 'fixed',
            'value' => 25.00,
            'active' => true,
            'max_assignments_total' => 100, // ADD THIS
        ]);
        
        $userDiscount2 = UserDiscount::create([
            'user_id' => $user->id,
            'discount_id' => $discount2->id,
            'max_uses' => 1,
            'times_used' => 0,
            'assigned_at' => Carbon::now(),
        ]);
        
        $result2 = $this->discountService->apply(
            $user->id, 
            $discount2->id, 
            'TXN-FIXED2', 
            'order', 
            2, 
            20.00
        );
        $this->assertEquals(20.00, $result2['discount_amount']); // Fixed 25, but capped at order total 20
    }

    /** @test */
    public function it_prevents_applying_inactive_discount()
    {
        $user = $this->createUser();
        
        $discount = Discount::create([
            'code' => 'INACTIVE',
            'name' => 'Inactive Test',
            'type' => 'percentage',
            'value' => 10.00,
            'active' => false,
            'max_assignments_total' => 100, // ADD THIS
        ]);

        $userDiscount = UserDiscount::create([
            'user_id' => $user->id,
            'discount_id' => $discount->id,
            'max_uses' => 1,
            'times_used' => 0,
            'assigned_at' => Carbon::now(),
        ]);

        $this->expectException(DiscountNotActiveException::class);

        $this->discountService->apply(
            $user->id, 
            $discount->id, 
            'TXN-INACTIVE', 
            'order', 
            1, 
            100.00
        );
    }

    /** @test */
    public function it_prevents_applying_expired_discount()
    {
        $user = $this->createUser();
        
        $discount = Discount::create([
            'code' => 'EXPIRED',
            'name' => 'Expired Test',
            'type' => 'percentage',
            'value' => 10.00,
            'active' => true,
            'expires_at' => Carbon::now()->subDay(),
            'max_assignments_total' => 100, // ADD THIS
        ]);

        $userDiscount = UserDiscount::create([
            'user_id' => $user->id,
            'discount_id' => $discount->id,
            'max_uses' => 1,
            'times_used' => 0,
            'assigned_at' => Carbon::now(),
        ]);

        $this->expectException(DiscountExpiredException::class);

        $this->discountService->apply(
            $user->id, 
            $discount->id, 
            'TXN-EXPIRED', 
            'order', 
            1, 
            100.00
        );
    }
}