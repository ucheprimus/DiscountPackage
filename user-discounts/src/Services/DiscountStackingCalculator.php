<?php

namespace Owner\UserDiscounts\Services;

use Illuminate\Support\Facades\Config;

class DiscountStackingCalculator
{
     protected $config;
    
    /**
     * Constructor - optionally inject config
     */
    public function __construct(array $config = null)
    {
        $this->config = $config;
    }
    
    /**
     * Get config value
     */
    protected function getConfig(string $key, $default = null)
    {
        if ($this->config !== null) {
            // Use injected config
            return $this->config[$key] ?? $default;
        }
        
        // Fall back to Laravel config
        return Config::get("user-discounts.{$key}", $default);
    }

    /**
     * Calculate stacked discounts for an order
     */
    public function calculateStackedDiscounts(array $eligibleDiscounts, float $orderTotal, array $categories = []): array
    {
        $maxPercentage = $this->getConfig('stacking.max_percentage', 80);
        $roundingConfig = $this->getConfig('rounding', ['precision' => 2, 'mode' => PHP_ROUND_HALF_UP]);


        $config = Config::get('user-discounts');
        $maxPercentage = $config['stacking']['max_percentage'] ?? 80;
        
        $appliedDiscounts = [];
        $totalDiscount = 0;
        $remainingTotal = $orderTotal;
        
        // Sort discounts by stacking order
        usort($eligibleDiscounts, function ($a, $b) {
            return ($a['discount']['stacking_order'] ?? 0) <=> ($b['discount']['stacking_order'] ?? 0);
        });

        // First, calculate what the total percentage discount would be without cap
        $totalPercentageDiscount = 0;
        $percentageDiscounts = [];
        
        foreach ($eligibleDiscounts as $eligible) {
            $discount = $eligible['discount'];
            
            // Skip if discount requires minimum purchase and order doesn't meet it
            if (!empty($discount['min_purchase_amount']) && $orderTotal < $discount['min_purchase_amount']) {
                continue;
            }
            
            // Skip if discount has category restrictions and order doesn't qualify
            if (!empty($discount['applicable_categories']) && !empty($categories)) {
                $intersection = array_intersect($discount['applicable_categories'], $categories);
                if (empty($intersection)) {
                    continue;
                }
            }
            
            if ($discount['type'] === 'percentage') {
                $percentageDiscounts[] = $eligible;
            }
        }
        
        // Apply percentage cap logic
        $totalUncappedPercentage = 0;
        foreach ($percentageDiscounts as $percentageDiscount) {
            $totalUncappedPercentage += $percentageDiscount['discount']['value'];
        }
        
        // If total percentage exceeds cap, we need to scale down
        $scaleFactor = 1;
        if ($totalUncappedPercentage > $maxPercentage) {
            $scaleFactor = $maxPercentage / $totalUncappedPercentage;
        }
        
        // Now apply discounts with scaling if needed
        foreach ($eligibleDiscounts as $eligible) {
            $discount = $eligible['discount'];
            
            // Skip validation checks (already done above)
            if (!empty($discount['min_purchase_amount']) && $orderTotal < $discount['min_purchase_amount']) {
                continue;
            }
            
            if (!empty($discount['applicable_categories']) && !empty($categories)) {
                $intersection = array_intersect($discount['applicable_categories'], $categories);
                if (empty($intersection)) {
                    continue;
                }
            }
            
            // Apply scaling to percentage discounts if needed
            $currentDiscount = $discount;
            if ($discount['type'] === 'percentage' && $scaleFactor < 1) {
                $currentDiscount = array_merge([], $discount); // Copy
                $currentDiscount['value'] = $discount['value'] * $scaleFactor;
            }
            
            // Calculate discount amount
            $discountAmount = $this->calculateSingleDiscount($currentDiscount, $remainingTotal);
            
            // Apply rounding
            $discountAmount = $this->applyRounding($discountAmount, $config['rounding'] ?? []);
            
            if ($discountAmount > 0) {
                $appliedDiscounts[] = [
                    'discount' => $discount,
                    'user_discount' => $eligible['user_discount'],
                    'discount_amount' => $discountAmount,
                    'remaining_uses' => $eligible['remaining_uses'] ?? null,
                    'applied_percentage' => $discount['type'] === 'percentage' ? $currentDiscount['value'] : null,
                ];
                
                $totalDiscount += $discountAmount;
                $remainingTotal = max(0, $remainingTotal - $discountAmount);
                
                // Stop if order total reaches zero
                if ($remainingTotal <= 0) {
                    break;
                }
            }
        }

        // Apply final rounding to total
        $totalDiscount = $this->applyRounding($totalDiscount, $config['rounding'] ?? []);
        
        return [
            'applied_discounts' => $appliedDiscounts,
            'total_discount' => $totalDiscount,
            'order_total_before' => $orderTotal,
            'order_total_after' => $orderTotal - $totalDiscount,
            'percentage_discount' => $orderTotal > 0 ? ($totalDiscount / $orderTotal * 100) : 0,
            'percentage_cap_applied' => $scaleFactor < 1,
            'max_percentage_cap' => $maxPercentage,
            'scale_factor' => $scaleFactor,
        ];
    }

    /**
     * Calculate a single discount amount
     */

        public function calculateSingleDiscount(array $discount, float $amount): float
    {
        if ($discount['type'] === 'percentage') {
            $discountAmount = ($amount * $discount['value']) / 100;
        } else { // fixed
            $discountAmount = min($discount['value'], $amount);
        }
        
        return $this->applyRounding($discountAmount, config('userdiscounts.rounding', ['precision' => 2, 'mode' => PHP_ROUND_HALF_UP]));
    }
    
    /**
     * Apply rounding rules
     */
    private function applyRounding(float $amount, array $roundingConfig): float
    {
        $precision = $roundingConfig['precision'] ?? 2;
        $mode = $roundingConfig['mode'] ?? PHP_ROUND_HALF_UP;
        
        return round($amount, $precision, $mode);
    }

    /**
     * Check if stacking would exceed percentage cap
     */
    public function wouldExceedPercentageCap(array $discounts, float $orderTotal): bool
    {
        $config = Config::get('user-discounts');
        $maxPercentage = $config['stacking']['max_percentage'] ?? 80;
        
        $totalPercentage = 0;
        
        foreach ($discounts as $discount) {
            if ($discount['type'] === 'percentage') {
                $totalPercentage += $discount['value'];
            }
        }
        
        return $totalPercentage > $maxPercentage;
    }
}