<?php

namespace Owner\UserDiscounts\Services;

use Owner\UserDiscounts\Models\Discount;
use Owner\UserDiscounts\Models\UserDiscount;
use Owner\UserDiscounts\Models\DiscountAudit;
use Owner\UserDiscounts\Events\DiscountAssigned;
use Owner\UserDiscounts\Events\DiscountRevoked;
use Owner\UserDiscounts\Events\DiscountApplied;
use Owner\UserDiscounts\Exceptions\DiscountNotActiveException;
use Owner\UserDiscounts\Exceptions\DiscountExpiredException;
use Owner\UserDiscounts\Exceptions\DiscountNotStartedException;
use Owner\UserDiscounts\Exceptions\UserUsageLimitReachedException;
use Owner\UserDiscounts\Exceptions\GlobalUsageLimitReachedException;
use Owner\UserDiscounts\Exceptions\DiscountAlreadyAssignedException;
use Owner\UserDiscounts\Exceptions\DiscountRevokedException;
use Owner\UserDiscounts\Exceptions\InvalidDiscountTypeException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Carbon\Carbon;
use Exception;

class DiscountService
{
    private $someService;

    public function __construct($someService = null)
    {
        $this->someService = $someService;
    }


    public function assign(int $userId, int $discountId): UserDiscount
{
    return DB::transaction(function () use ($userId, $discountId) {
        $discount = Discount::findOrFail($discountId);
        
        $existing = UserDiscount::where('user_id', $userId)
            ->where('discount_id', $discountId)
            ->first();
            
        if ($existing) {
            if ($existing->revoked_at) {
                $existing->update([
                    'revoked_at' => null,
                    'assigned_at' => now(),
                ]);
                return $existing;
            } else {
                throw new DiscountAlreadyAssignedException(
                    sprintf('Discount %s is already assigned to user %s', $discount->code, $userId)
                );
            }
        }
        
        // Check ASSIGNMENT limit (new field)
        if ($discount->max_assignments_total !== null) {
            $totalAssignments = UserDiscount::where('discount_id', $discountId)->count();
            if ($totalAssignments >= $discount->max_assignments_total) {
                throw new GlobalUsageLimitReachedException(
                    sprintf('Maximum assignments reached for discount %s. Limit: %d, Current: %d', 
                        $discount->code, 
                        $discount->max_assignments_total,
                        $totalAssignments
                    )
                );
            }
        }
        
        // Check USAGE limit (existing field - times_used_total)
        if ($discount->max_uses_total !== null && $discount->times_used_total >= $discount->max_uses_total) {
            throw new GlobalUsageLimitReachedException(
                sprintf('Global usage limit reached for discount %s. Used: %d, Limit: %d', 
                    $discount->code, 
                    $discount->times_used_total,
                    $discount->max_uses_total
                )
            );
        }
        
        $userDiscount = UserDiscount::create([
            'user_id' => $userId,
            'discount_id' => $discountId,
            'max_uses' => $discount->max_uses_per_user,
            'times_used' => 0,
            'assigned_at' => now(),
        ]);
        
        event(new DiscountAssigned($userId, $discountId));
        
        return $userDiscount;
    });
}

    public function revoke(int $userId, int $discountId, string $reason = null): UserDiscount
    {
        return DB::transaction(function () use ($userId, $discountId, $reason) {
            $userDiscount = UserDiscount::where('user_id', $userId)
                ->where('discount_id', $discountId)
                ->firstOrFail();

            if ($userDiscount->revoked_at) {
                throw new DiscountRevokedException(
                    sprintf('Discount %s has already been revoked for user %s', $discountId, $userId)
                );
            }

            $userDiscount->update([
                'revoked_at' => now(),
            ]);

            event(new DiscountRevoked($userId, $discountId, $reason));

            return $userDiscount;
        });
    }



    public function apply(int $userId, int $discountId, string $transactionId, string $auditableType, int $auditableId, float $orderTotal): array
    {
        $lockKey = "discount_apply:{$userId}:{$discountId}:{$transactionId}";
        $lock = Cache::lock($lockKey, 10);

        if (!$lock->get()) {
            throw new Exception('Could not acquire lock for discount application');
        }

        try {
            return DB::transaction(function () use ($userId, $discountId, $transactionId, $auditableType, $auditableId, $orderTotal) {
                $discount = Discount::findOrFail($discountId);
                $userDiscount = UserDiscount::where('user_id', $userId)
                    ->where('discount_id', $discountId)
                    ->firstOrFail();

                // Validate eligibility
                $this->validateEligibility($discount, $userDiscount);

                // Calculate discount amount
                $calculator = new DiscountStackingCalculator();
                $discountAmount = $calculator->calculateSingleDiscount([
                    'type' => $discount->type,
                    'value' => $discount->value,
                ], $orderTotal);

                // Update usage counters
                $userDiscount->increment('times_used');
                $discount->increment('times_used_total');

                // Create audit log
                $audit = DiscountAudit::create([
                    'user_id' => $userId,
                    'discount_id' => $discountId,
                    'action' => 'applied',
                    'auditable_type' => $auditableType,
                    'auditable_id' => $auditableId,
                    'discount_amount' => $discountAmount,
                    'order_total_before' => $orderTotal,
                    'order_total_after' => $orderTotal - $discountAmount,
                    'metadata' => ['transaction_id' => $transactionId],
                ]);

                event(new DiscountApplied($userId, $discountId, $auditableType, $auditableId, $discountAmount));

                return [
                    'discount_amount' => $discountAmount,
                    'new_total' => $orderTotal - $discountAmount,
                    'audit_id' => $audit->id,
                ];
            });
        } finally {
            $lock->release();
        }
    }

    public function eligibleFor(int $userId): array
    {
        $userDiscounts = UserDiscount::where('user_id', $userId)
            ->whereNull('revoked_at')
            ->with('discount')
            ->get();

        $eligible = [];

        foreach ($userDiscounts as $userDiscount) {
            $discount = $userDiscount->discount;

            try {
                $this->validateEligibility($discount, $userDiscount);
                $eligible[] = [
                    'discount_id' => $discount->id,
                    'code' => $discount->code,
                    'name' => $discount->name,
                    'type' => $discount->type,
                    'value' => $discount->value,
                    'max_uses_per_user' => $userDiscount->max_uses,
                    'times_used' => $userDiscount->times_used,
                    'stacking_order' => $discount->stacking_order,
                ];
            } catch (Exception $e) {
                // Skip ineligible discounts
                continue;
            }
        }

        // Sort by stacking order if stacking is enabled
        if (config('userdiscounts.stacking.enabled')) {
            usort($eligible, function ($a, $b) {
                return $a['stacking_order'] <=> $b['stacking_order'];
            });
        }

        return $eligible;
    }

    private function validateEligibility(Discount $discount, UserDiscount $userDiscount): void
    {
        // Check if discount is active
        if (!$discount->active) {
            throw new DiscountNotActiveException(
                sprintf('Discount %s is not active', $discount->code)
            );
        }

        // Check start date
        if ($discount->starts_at && $discount->starts_at->isFuture()) {
            throw new DiscountNotStartedException(
                sprintf('Discount %s starts at %s', $discount->code, $discount->starts_at->toDateTimeString())
            );
        }

        // Check expiration
        if ($discount->expires_at && $discount->expires_at->isPast()) {
            throw new DiscountExpiredException(
                sprintf('Discount %s expired at %s', $discount->code, $discount->expires_at->toDateTimeString())
            );
        }

        // Check user usage limit
        if ($userDiscount->max_uses !== null && $userDiscount->times_used >= $userDiscount->max_uses) {
            throw new UserUsageLimitReachedException(
                sprintf('User usage limit reached for discount %s', $discount->code)
            );
        }

        // Check global usage limit
        if ($discount->max_uses_total !== null && $discount->times_used_total >= $discount->max_uses_total) {
            throw new GlobalUsageLimitReachedException(
                sprintf('Global usage limit reached for discount %s', $discount->code)
            );
        }

        // Check if revoked
        if ($userDiscount->revoked_at) {
            throw new DiscountRevokedException(
                sprintf('Discount %s has been revoked', $discount->code)
            );
        }

        // Validate discount type
        if (!in_array($discount->type, ['percentage', 'fixed'])) {
            throw new InvalidDiscountTypeException(
                sprintf('Invalid discount type: %s', $discount->type)
            );
        }
    }

    /**
     * Apply stacked discounts
     */
    public function applyStackedDiscounts(
        int $userId,
        array $discountIds,
        string $transactionId,
        string $auditableType,
        int $auditableId,
        float $orderTotal,
        array $categories = []
    ): array {
        $eligibleDiscounts = [];

        foreach ($discountIds as $discountId) {
            try {
                $discount = Discount::findOrFail($discountId);
                $userDiscount = UserDiscount::where('user_id', $userId)
                    ->where('discount_id', $discountId)
                    ->firstOrFail();

                $this->validateEligibility($discount, $userDiscount);

                $eligibleDiscounts[] = [
                    'discount_id' => $discount->id,
                    'type' => $discount->type,
                    'value' => $discount->value,
                    'stacking_order' => $discount->stacking_order,
                ];
            } catch (Exception $e) {
                continue;
            }
        }

        $calculator = new DiscountStackingCalculator();
        $result = $calculator->calculateStackedDiscounts($eligibleDiscounts, $orderTotal, $categories);

        DB::transaction(function () use ($userId, $eligibleDiscounts, $transactionId, $auditableType, $auditableId, $orderTotal, $result) {
            foreach ($result['applied_discounts'] as $appliedDiscount) {
                $discount = Discount::find($appliedDiscount['discount_id']);
                $userDiscount = UserDiscount::where('user_id', $userId)
                    ->where('discount_id', $appliedDiscount['discount_id'])
                    ->first();

                $userDiscount->increment('times_used');
                $discount->increment('times_used_total');

                DiscountAudit::create([
                    'user_id' => $userId,
                    'discount_id' => $appliedDiscount['discount_id'],
                    'action' => 'applied',
                    'auditable_type' => $auditableType,
                    'auditable_id' => $auditableId,
                    'discount_amount' => $appliedDiscount['discount_amount'],
                    'order_total_before' => $appliedDiscount['order_total_before'],
                    'order_total_after' => $appliedDiscount['order_total_after'],
                    'metadata' => [
                        'transaction_id' => $transactionId,
                        'stacked' => true,
                        'stacking_order' => $appliedDiscount['stacking_order'],
                    ],
                ]);

                event(new DiscountApplied($userId, $appliedDiscount['discount_id'], $auditableType, $auditableId, $appliedDiscount['discount_amount']));
            }
        });

        return $result;
    }

    /**
     * Calculate discount amount
     */
    private function calculateDiscount(Discount $discount, float $orderTotal): float
    {
        switch ($discount->type) {
            case 'percentage':
                $amount = ($discount->value / 100) * $orderTotal;
                break;
            case 'fixed':
                $amount = min($discount->value, $orderTotal);
                break;
            default:
                $amount = 0;
        }

        return round($amount, 2);
    }

    /**
     * Check if user is eligible for a specific discount
     */
    public function isEligible(int $userId, int $discountId): bool
    {
        try {
            $discount = Discount::findOrFail($discountId);
            $userDiscount = UserDiscount::where('user_id', $userId)
                ->where('discount_id', $discountId)
                ->whereNull('revoked_at')
                ->first();

            if (!$userDiscount) {
                return false;
            }

            $this->validateEligibility($discount, $userDiscount);
            return true;
        } catch (Exception $e) {
            return false;
        }
    }

    /**
     * Get user's assigned discounts
     */
    public function getAssignedDiscounts(int $userId): array
    {
        return UserDiscount::where('user_id', $userId)
            ->whereNull('revoked_at')
            ->with('discount')
            ->get()
            ->map(function ($userDiscount) {
                return [
                    'discount' => $userDiscount->discount,
                    'user_discount' => $userDiscount,
                    'remaining_uses' => $userDiscount->remainingUses(),
                ];
            })
            ->toArray();
    }
}
