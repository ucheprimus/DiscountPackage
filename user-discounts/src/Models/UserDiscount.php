<?php

namespace Owner\UserDiscounts\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserDiscount extends Pivot
{
    protected $table = 'user_discounts';

    public $incrementing = true;
    protected $primaryKey = 'id';

    protected $fillable = [
        'user_id',
        'discount_id',
        'times_used',
        'max_uses',
        'assigned_at',
        'revoked_at',
    ];

    protected $casts = [
        'times_used' => 'integer',
        'max_uses' => 'integer',
        'assigned_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    protected $dates = [
        'assigned_at',
        'revoked_at',
    ];

    /**
     * Get the discount
     */
    public function discount(): BelongsTo
    {
        return $this->belongsTo(
            Discount::class,
            'discount_id'
        );
    }

    /**
     * Get the user
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(
            \App\Models\User::class,
            'user_id'
        );
    }

    /**
     * Check if assignment is active (not revoked)
     */
    public function isActive(): bool
    {
        return is_null($this->revoked_at);
    }

    /**
     * Check if user has reached their usage limit
     */
    public function usageLimitReached(): bool
    {
        $maxUses = $this->max_uses ?? $this->discount->max_uses_per_user ?? null;
        
        if (!$maxUses) {
            return false;
        }

        return $this->times_used >= $maxUses;
    }

    /**
     * Get remaining uses for this user
     */
    public function remainingUses(): ?int
    {
        $maxUses = $this->max_uses ?? $this->discount->max_uses_per_user ?? null;
        
        if (!$maxUses) {
            return null;
        }

        return max(0, $maxUses - $this->times_used);
    }

    /**
     * Check if assignment is valid (active and within usage limits)
     */
    public function isValid(): bool
    {
        return $this->isActive() && !$this->usageLimitReached();
    }
}