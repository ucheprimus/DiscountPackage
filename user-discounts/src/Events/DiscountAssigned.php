<?php

namespace Owner\UserDiscounts\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Owner\UserDiscounts\Models\UserDiscount;

class DiscountAssigned
{
    use Dispatchable, SerializesModels;

    public $userId;
    public $discountId;

    /**
     * Create a new event instance.
     */
    public function __construct(int $userId, int $discountId)
    {
        $this->userId = $userId;
        $this->discountId = $discountId;
    }
}