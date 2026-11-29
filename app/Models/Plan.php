<?php

namespace App\Models;

use App\Enums\BillingCycle;
use App\Enums\SubscriptionPlan;
use Illuminate\Database\Eloquent\Model;

/**
 * A SaaS plan (Free, Pro, Premium). Prices and limits are edited by admins;
 * config/tradepilot.php only holds the defaults the rows were created from.
 */
class Plan extends Model
{
    protected $fillable = [
        'name', 'description', 'price_monthly', 'price_yearly', 'currency',
        'limits', 'features', 'is_active', 'sort_order',
    ];

    /** @var array<string, self|null> */
    private static array $cache = [];

    protected function casts(): array
    {
        return [
            'price_monthly' => 'decimal:2',
            'price_yearly' => 'decimal:2',
            'limits' => 'array',
            'features' => 'array',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => self::$cache = []);
        static::deleted(fn () => self::$cache = []);
    }

    public static function forSlug(SubscriptionPlan|string $slug): ?self
    {
        $slug = $slug instanceof SubscriptionPlan ? $slug->value : $slug;

        return self::$cache[$slug] ??= self::query()->where('slug', $slug)->first();
    }

    public static function flushCache(): void
    {
        self::$cache = [];
    }

    public function slugEnum(): SubscriptionPlan
    {
        return SubscriptionPlan::from($this->slug);
    }

    public function isFree(): bool
    {
        return $this->slug === SubscriptionPlan::Free->value;
    }

    public function price(BillingCycle $cycle): string
    {
        return $cycle === BillingCycle::Yearly ? (string) $this->price_yearly : (string) $this->price_monthly;
    }

    /**
     * Limit for a key; null means unlimited. Keys missing from the row fall
     * back to the config default for this plan, then to 0.
     */
    public function limit(string $key): ?int
    {
        $limits = $this->limits ?? [];
        if (array_key_exists($key, $limits)) {
            return $limits[$key] === null ? null : (int) $limits[$key];
        }
        $default = config("tradepilot.plans.{$this->slug}.limits");

        return is_array($default) && array_key_exists($key, $default) ? $default[$key] : 0;
    }
}
