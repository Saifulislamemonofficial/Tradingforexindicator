<?php

namespace App\Models;

use App\Enums\SubscriptionStatus;
use App\Models\Scopes\OwnedByAuthenticatedUserScope;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Only profile fields are mass assignable. `is_admin`, `email_verified_at`
     * and login metadata are set explicitly by trusted code.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'timezone',
        'base_currency',
        'theme',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'referred_at' => 'datetime',
            'product_emails' => 'boolean',
            'suspended_at' => 'datetime',
        ];
    }

    public function tradingAccounts(): HasMany
    {
        return $this->hasMany(TradingAccount::class);
    }

    public function trades(): HasMany
    {
        return $this->hasMany(Trade::class);
    }

    public function tradingStrategies(): HasMany
    {
        return $this->hasMany(TradingStrategy::class);
    }

    public function tradingSessions(): HasMany
    {
        return $this->hasMany(TradingSession::class);
    }

    public function tradingNotes(): HasMany
    {
        return $this->hasMany(TradingNote::class);
    }

    public function tradeScreenshots(): HasMany
    {
        return $this->hasMany(TradeScreenshot::class);
    }

    public function riskSettings(): HasMany
    {
        return $this->hasMany(RiskSetting::class);
    }

    /**
     * The user's default risk rules (not tied to a specific account).
     */
    public function defaultRiskSetting(): HasOne
    {
        return $this->hasOne(RiskSetting::class)->whereNull('trading_account_id');
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /**
     * The current subscription: the latest one that is active or trialing.
     * The relation is already limited to this user, so the auth-based tenant
     * scope is removed; otherwise an admin looking at another user would
     * get null.
     */
    public function subscription(): HasOne
    {
        return $this->hasOne(Subscription::class)
            ->withoutGlobalScope(OwnedByAuthenticatedUserScope::class)
            ->whereIn('status', [SubscriptionStatus::Active->value, SubscriptionStatus::Trialing->value])
            ->orderByDesc('id');
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function paymentRequests(): HasMany
    {
        return $this->hasMany(PaymentRequest::class);
    }

    public function isSuspended(): bool
    {
        // Raw attribute: freshly created models do not carry the column yet.
        return ($this->attributes['suspended_at'] ?? null) !== null;
    }

    /**
     * Limit of the user's current plan; null means unlimited.
     */
    public function planLimit(string $key): ?int
    {
        $subscription = $this->subscription;
        if ($subscription) {
            return $subscription->limit($key);
        }
        $free = Plan::forSlug('free');

        return $free ? $free->limit($key) : config("tradepilot.plans.free.limits.{$key}");
    }

    public function initials(): string
    {
        return collect(preg_split('/\s+/', trim($this->name)))
            ->filter()
            ->take(2)
            ->map(fn (string $part) => mb_strtoupper(mb_substr($part, 0, 1)))
            ->implode('');
    }

    public function referrer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referred_by');
    }

    public function referrals(): HasMany
    {
        return $this->hasMany(User::class, 'referred_by');
    }

    /**
     * The user's referral code, created on first use (8 characters, no
     * look-alike letters).
     */
    public function ensureReferralCode(): string
    {
        $code = $this->attributes['referral_code'] ?? null;
        if ($code) {
            return $code;
        }
        do {
            $code = substr(str_shuffle(str_repeat('ABCDEFGHJKLMNPQRSTUVWXYZ23456789', 3)), 0, 8);
        } while (static::query()->where('referral_code', $code)->exists());
        $this->forceFill(['referral_code' => $code])->save();

        return $code;
    }
}
