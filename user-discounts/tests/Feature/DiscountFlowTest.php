<?php

namespace Owner\UserDiscounts\Tests\Feature;

use Owner\UserDiscounts\Tests\TestCase;
use Owner\UserDiscounts\Models\Discount;
use Owner\UserDiscounts\Models\UserDiscount;
use Owner\UserDiscounts\Models\DiscountAudit;
use Owner\UserDiscounts\Events\DiscountAssigned;
use Owner\UserDiscounts\Events\DiscountRevoked;
use Owner\UserDiscounts\Events\DiscountApplied;
use Owner\UserDiscounts\Exceptions\DiscountNotActiveException;
use Owner\UserDiscounts\Exceptions\DiscountExpiredException;
use Owner\UserDiscounts\Exceptions\UserUsageLimitReachedException;
use Illuminate\Support\Facades\Event;
use Illuminate\Foundation\Testing\RefreshDatabase;

class DiscountFlowTest extends TestCase
{
    use RefreshDatabase;

    /** @test */
    public function it_can_complete_discount_lifecycle()
    {
        Event::fake();
        
        // Create a test user
        $user = $this->createUser();
        
        // Create a discount
        $discount = Discount::create([
            'code' => 'TEST20',
            'name' => 'Test 20% Off',
            'type' => 'percentage',
            'value' => 20,
            'max_uses_total' => 100,
            'max_uses_per_user' => 5,
            'stacking_order' => 1,
            'active' => true,
        ]);
        
        // Assign discount to user
        $userDiscount = app(\Owner\UserDiscounts\Services\DiscountService::class)
            ->assign($user->id, $discount->id);
        
        // Verify assignment
        $this->assertDatabaseHas('user_discounts', [
            'user_id' => $user->id,
            'discount_id' => $discount->id,
            'revoked_at' => null,
        ]);
        
        Event::assertDispatched(DiscountAssigned::class, function ($event) use ($user, $discount) {
            return $event->userId === $user->id && $event->discountId === $discount->id;
        });
        
        // Check eligibility
        $eligible = app(\Owner\UserDiscounts\Services\DiscountService::class)
            ->eligibleFor($user->id);
        
        $this->assertCount(1, $eligible);
        $this->assertEquals($discount->id, $eligible[0]['discount_id']);
        
        // Apply discount
        $transactionId = 'ORD-' . uniqid();
        $result = app(\Owner\UserDiscounts\Services\DiscountService::class)
            ->apply($user->id, $discount->id, $transactionId, 'order', 1, 100.00);
        
        // Verify discount application
        $this->assertEquals(20.00, $result['discount_amount']);
        $this->assertEquals(80.00, $result['new_total']);
        
        // Verify audit log
        $this->assertDatabaseHas('discount_audits', [
            'user_id' => $user->id,
            'discount_id' => $discount->id,
            'action' => 'applied',
            'auditable_type' => 'order',
            'auditable_id' => 1,
            'discount_amount' => 20.00,
        ]);
        
        // Verify usage count updated
        $userDiscount->refresh();
        $this->assertEquals(1, $userDiscount->times_used);
        
        $discount->refresh();
        $this->assertEquals(1, $discount->times_used_total);
        
        Event::assertDispatched(DiscountApplied::class);
        
        // Revoke discount
        $revoked = app(\Owner\UserDiscounts\Services\DiscountService::class)
            ->revoke($user->id, $discount->id, 'Test revocation');
        
        $this->assertNotNull($revoked->revoked_at);
        
        Event::assertDispatched(DiscountRevoked::class);
    }
    
    /** @test */
 
    /** @test */
public function it_throws_exception_when_applying_expired_discount()
{
    $this->expectException(\Owner\UserDiscounts\Exceptions\DiscountExpiredException::class);
    
    $user = $this->createUser();
    
    $discount = Discount::create([
        'code' => 'EXPIRED',
        'name' => 'Expired Discount',
        'type' => 'percentage',
        'value' => 10,
        'active' => true,
        'expires_at' => now()->subDay(),
    ]);
    
    $userDiscount = UserDiscount::create([
        'user_id' => $user->id,
        'discount_id' => $discount->id,
        'times_used' => 0,
        'max_uses' => 5,
        'assigned_at' => now(),
    ]);
    
    $service = app(\Owner\UserDiscounts\Services\DiscountService::class);
    
    // This should throw DiscountExpiredException when we try to apply
    $service->apply($user->id, $discount->id, 'TEST-EXPIRED', 'order', 1, 100.00);
}
    
    /** @test */
    public function it_throws_exception_when_usage_limit_reached()
    {
        $this->expectException(UserUsageLimitReachedException::class);
        
        $user = $this->createUser();
        
        $discount = Discount::create([
            'code' => 'LIMIT5',
            'name' => 'Limited Discount',
            'type' => 'percentage',
            'value' => 10,
            'active' => true,
        ]);
        
        $userDiscount = UserDiscount::create([
            'user_id' => $user->id,
            'discount_id' => $discount->id,
            'times_used' => 5,
            'max_uses' => 5, // User has reached limit
            'assigned_at' => now(),
        ]);
        
        $service = app(\Owner\UserDiscounts\Services\DiscountService::class);
        
        // This should throw UserUsageLimitReachedException
        $service->validateEligibility($discount, $userDiscount);
    }
    
    /** @test */
    public function it_throws_exception_for_inactive_discount()
    {
        $this->expectException(DiscountNotActiveException::class);
        
        $user = $this->createUser();
        
        $discount = Discount::create([
            'code' => 'INACTIVE',
            'name' => 'Inactive Discount',
            'type' => 'percentage',
            'value' => 10,
            'active' => false, // Discount is inactive
        ]);
        
        $userDiscount = UserDiscount::create([
            'user_id' => $user->id,
            'discount_id' => $discount->id,
            'times_used' => 0,
            'max_uses' => 5,
            'assigned_at' => now(),
        ]);
        
        $service = app(\Owner\UserDiscounts\Services\DiscountService::class);
        
        // This should throw DiscountNotActiveException
        $service->validateEligibility($discount, $userDiscount);
    }
}