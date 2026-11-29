<?php

namespace App\Models;

use App\Enums\BillingCycle;
use App\Enums\SubscriptionPlan;
use App\Enums\SubscriptionStatus;
use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * SaaS subscription. Payment provider integration comes later; for now
 * subscriptions are created internally (every new user gets Free).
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
     * Plan limit from config/tradepilot.php, e.g. limit('trading_accounts').
     */
    public function limit(string $key): ?int
    {
        return config("tradepilot.plans.{$this->plan->value}.limits.{$key}");
    }
}
