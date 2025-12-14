<?php

namespace Owner\UserDiscounts\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static \Owner\UserDiscounts\Models\UserDiscount assign(\Illuminate\Database\Eloquent\Model $user, string $discountCode, ?int $maxUses = null)
 * @method static bool revoke(\Owner\UserDiscounts\Models\UserDiscount $userDiscount)
 * @method static \Illuminate\Support\Collection eligibleFor(\Illuminate\Database\Eloquent\Model $user, float $orderAmount)
 * @method static array apply(\Illuminate\Database\Eloquent\Model $user, array $discountIds, $order)
 * @method static \Owner\UserDiscounts\Services\DiscountService getFacadeRoot()
 *
 * @see \Owner\UserDiscounts\Services\DiscountService
 */
class DiscountFacade extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'user-discount';
    }
}