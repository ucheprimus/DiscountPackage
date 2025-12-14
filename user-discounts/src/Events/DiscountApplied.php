<?php

namespace Owner\UserDiscounts\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class DiscountApplied
{
    use Dispatchable, SerializesModels;

    public $userId;
    public $discountId;
    public $auditableType;
    public $auditableId;
    public $discountAmount;

    /**
     * Create a new event instance.
     */
    public function __construct(int $userId, int $discountId, string $auditableType, int $auditableId, float $discountAmount)
    {
        $this->userId = $userId;
        $this->discountId = $discountId;
        $this->auditableType = $auditableType;
        $this->auditableId = $auditableId;
        $this->discountAmount = $discountAmount;
    }
}