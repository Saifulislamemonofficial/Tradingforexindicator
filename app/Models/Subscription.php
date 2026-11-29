<?php

namespace App\Models;

use App\Enums\BillingCycle;
use App\Enums\SubscriptionPlan;
use App\Enums\SubscriptionStatus;
use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * SaaS subscription. Every new user gets Free; paid plans are activated only
 * by App\Services\Billing\SubscriptionManager after a confirmed payment.
 * `provider` is null (Free), "offline" or "complimentary" (granted by an admin).
 */
class Subscription extends Model
{
    use BelongsToUser, HasFactory;

    protected $fillable = [
        'plan', 'status', 'billing_cycle', 'price', 'currency', 'provider',
        'provider_subscription_id', 'trial_ends_at', 'current_period_start',
        'current_period_end', 'canceled_at',
    ];

    protected function casts(): array
    {
        return [
            'plan' => SubscriptionPlan::class,
            'status' => SubscriptionStatus::class,
            'billing_cycle' => BillingCycle::class,
            'price' => 'decimal:2',
            'trial_ends_at' => 'datetime',
            'current_period_start' => 'datetime',
            'current_period_end' => 'datetime',
            'canceled_at' => 'datetime',
        ];
    }

    public function isActive(): bool
    {
        return in_array($this->status, [SubscriptionStatus::Active, SubscriptionStatus::Trialing], true)
            && ($this->current_period_end === null || $this->current_period_end->isFuture());
    }

    /**
     * Plan limit from the plans table (admin-configurable), e.g.
     * limit('trading_accounts'). Null means unlimited.
     */
    public function limit(string $key): ?int
    {
        $plan = Plan::forSlug($this->plan);

        return $plan ? $plan->limit($key) : config("tradepilot.plans.{$this->plan->value}.limits.{$key}");
    }

    public function planModel(): ?Plan
    {
        return Plan::forSlug($this->plan);
    }

    public function isComplimentary(): bool
    {
        return $this->provider === 'complimentary';
    }

    public function isPaid(): bool
    {
        return $this->plan !== SubscriptionPlan::Free && ! $this->isComplimentary();
    }

    public function grantedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by');
    }
}
