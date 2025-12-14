<?php

namespace Owner\UserDiscounts\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Owner\UserDiscounts\Models\UserDiscount;

class DiscountRevoked
{
    use Dispatchable, SerializesModels;

    public $userId;
    public $discountId;
    public $reason;

    /**
     * Create a new event instance.
     */
    public function __construct(int $userId, int $discountId, ?string $reason = null)
    {
        $this->userId = $userId;
        $this->discountId = $discountId;
        $this->reason = $reason;
    }
}