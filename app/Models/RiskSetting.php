<?php

namespace App\Models;

use App\Exceptions\TenantViolationException;
use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

/**
 * Risk rules. trading_account_id = null is the user's default; an account row
 * overrides it. Only one default row per user is allowed.
 */
class RiskSetting extends Model
{
    use BelongsToUser, HasFactory;

    protected $fillable = [
        'trading_account_id', 'max_risk_per_trade_percent', 'max_daily_loss_percent',
        'max_weekly_loss_percent', 'max_drawdown_percent', 'max_open_trades',
        'max_trades_per_day', 'min_risk_reward_ratio', 'alerts_enabled',
    ];

    protected function casts(): array
    {
        return [
            'max_risk_per_trade_percent' => 'decimal:2',
            'max_daily_loss_percent' => 'decimal:2',
            'max_weekly_loss_percent' => 'decimal:2',
            'max_drawdown_percent' => 'decimal:2',
            'min_risk_reward_ratio' => 'decimal:2',
            'max_open_trades' => 'integer',
            'max_trades_per_day' => 'integer',
            'alerts_enabled' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (RiskSetting $setting) {
            foreach (['max_risk_per_trade_percent', 'max_daily_loss_percent', 'max_weekly_loss_percent', 'max_drawdown_percent'] as $field) {
                $value = $setting->getAttribute($field);
                if ($value !== null && ((float) $value <= 0 || (float) $value > 100)) {
                    throw new InvalidArgumentException("{$field} must be between 0 and 100.");
                }
            }

            if ($setting->trading_account_id === null) {
                $duplicate = static::query()->withoutGlobalScopes()
                    ->where('user_id', $setting->user_id)
                    ->whereNull('trading_account_id')
                    ->when($setting->exists, fn ($q) => $q->whereKeyNot($setting->getKey()))
                    ->exists();

                if ($duplicate) {
                    throw new TenantViolationException('A user can only have one default risk setting.');
                }
            }
        });
    }

    public function tenantRelations(): array
    {
        return ['trading_account_id' => TradingAccount::class];
    }

    public function tradingAccount(): BelongsTo
    {
        return $this->belongsTo(TradingAccount::class);
    }

    public function isDefault(): bool
    {
        return $this->trading_account_id === null;
    }
}
