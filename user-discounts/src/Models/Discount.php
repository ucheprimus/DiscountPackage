<?php

namespace Owner\UserDiscounts\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Owner\UserDiscounts\Tests\Models\User;

class Discount extends Model
{
    use SoftDeletes;

    // Remove the constructor and just set the table directly
    protected $table = 'discounts';

    protected $fillable = [
        'code',
        'name',
        'type',
        'value',
        'max_uses_total',
        'max_uses_per_user',
        'stacking_order',
        'active',
        'starts_at',
        'expires_at',
        'metadata',
            'used_count_total', // Add this
                'times_used_total', // Make sure this is here
    'max_assignments_total', // And this too

    ];

    protected $casts = [
        'type' => 'string',
        'value' => 'decimal:2',
        'max_uses_total' => 'integer',
        'max_uses_per_user' => 'integer',
        'stacking_order' => 'integer',
        'active' => 'boolean',
        'starts_at' => 'datetime',
        'expires_at' => 'datetime',
        'metadata' => 'array',
            'used_count_total' => 'integer',

    ];

    protected $dates = [
        'starts_at',
        'expires_at',
        'deleted_at',
    ];

    /**
     * Users who have this discount assigned
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(
            User::class, // Default user model
            'user_discounts',
            'discount_id',
            'user_id'
        )->using(UserDiscount::class)
         ->withPivot(['times_used', 'max_uses', 'assigned_at', 'revoked_at'])
         ->withTimestamps();
    }


    public function globalLimitReached(): bool
{
    if (!$this->max_uses_total) {
        return false;
    }

    $used = $this->used_count_total ?? 0;
    return $used >= $this->max_uses_total;
}

    /**
     * Audit logs for this discount
     */
    public function audits(): HasMany
    {
        return $this->hasMany(
            DiscountAudit::class,
            'discount_id'
        );
    }

    /**
     * Check if discount is expired
     */
    public function isExpired(): bool
    {
        if (!$this->expires_at) {
            return false;
        }
        
        return $this->expires_at->isPast();
    }

    /**
     * Check if discount is active (not expired and active flag is true)
     */
    public function isActive(): bool
    {
        return $this->active && !$this->isExpired();
    }

    /**
     * Check if discount has started
     */
    public function hasStarted(): bool
    {
        if (!$this->starts_at) {
            return true;
        }
        
        return $this->starts_at->isPast();
    }

    /**
     * Check if discount is currently valid
     */
    public function isValid(): bool
    {
        return $this->isActive() && $this->hasStarted();
    }
}