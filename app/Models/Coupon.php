<?php

namespace App\Models;

use App\Enums\BillingCycle;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Discount code managed by admins. A coupon only lowers the amount the
 * customer is asked to pay; the plan is still activated only after an admin
 * verifies the (discounted) payment.
 */
class Coupon extends Model
{
    public const TYPES = ['percent' => 'Percent off', 'fixed' => 'Fixed amount off'];

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'value' => 'decimal:2',
            'plans' => 'array',
            'billing_cycles' => 'array',
            'max_redemptions' => 'integer',
            'max_per_user' => 'integer',
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public static function normaliseCode(string $code): string
    {
        return strtoupper(preg_replace('/\s+/', '', $code));
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(CouponRedemption::class)->withoutGlobalScopes();
    }

    /**
     * Discount for a price, never more than the price itself (2 dp, half up).
     */
    public function discountFor(string $price): string
    {
        $price = BigDecimal::of($price);
        $discount = $this->type === 'percent'
            ? $price->multipliedBy($this->value)->dividedBy(100, 2, RoundingMode::HALF_UP)
            : BigDecimal::of($this->value);

        return (string) ($discount->isGreaterThan($price) ? $price : $discount)->toScale(2, RoundingMode::HALF_UP);
    }

    public function appliesTo(Plan $plan, BillingCycle $cycle): bool
    {
        return (empty($this->plans) || in_array($plan->slug, $this->plans, true))
            && (empty($this->billing_cycles) || in_array($cycle->value, $this->billing_cycles, true))
            && ($this->type === 'percent' || $this->currency === null || $this->currency === $plan->currency);
    }

    public function label(): string
    {
        return $this->type === 'percent'
            ? rtrim(rtrim((string) $this->value, '0'), '.').'% off'
            : $this->value.' '.($this->currency ?? '').' off';
    }

    /** Redemptions that use up the coupon (waiting for review or redeemed). */
    public function usedCount(?int $userId = null): int
    {
        return $this->redemptions()->whereIn('status', ['reserved', 'redeemed'])
            ->when($userId, fn ($q) => $q->where('user_id', $userId))->count();
    }
}
