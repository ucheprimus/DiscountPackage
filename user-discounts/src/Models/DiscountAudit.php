<?php

namespace Owner\UserDiscounts\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class DiscountAudit extends Model
{
    protected $table = 'discount_audits';

    protected $fillable = [
        'user_id',
        'discount_id',
        'action',
        'auditable_id',
        'auditable_type',
        'discount_amount',
        'order_total_before',
        'order_total_after',
        'metadata',
    ];

    protected $casts = [
        'action' => 'string',
        'discount_amount' => 'decimal:2',
        'order_total_before' => 'decimal:2',
        'order_total_after' => 'decimal:2',
        'metadata' => 'array',
    ];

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
     * Get the auditable model (Order, Cart, etc.)
     */
    public function auditable(): MorphTo
    {
        return $this->morphTo();
    }
}