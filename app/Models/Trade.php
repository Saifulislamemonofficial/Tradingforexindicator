<?php

namespace App\Models;

use App\Enums\TradeDirection;
use App\Enums\TradeSource;
use App\Enums\TradeStatus;
use App\Models\Concerns\BelongsToUser;
use App\Models\Concerns\HasPublicId;
use App\Support\Decimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A position on a trading account.
 *
 * `profit` is the broker-reported gross result in account currency.
 * `net_profit` is always recalculated on save as profit + commission + swap
 * (brokers report commission and swap as signed values), using exact
 * decimal arithmetic.
 */
class Trade extends Model
{
    use BelongsToUser, HasFactory, HasPublicId, SoftDeletes;

    protected $fillable = [
        'trading_account_id', 'trading_strategy_id', 'trading_session_id', 'broker_ticket',
        'position_id', 'symbol', 'direction', 'status', 'source', 'volume', 'open_price',
        'close_price', 'stop_loss', 'take_profit', 'opened_at', 'closed_at', 'commission',
        'swap', 'profit', 'risk_amount', 'rating', 'emotion', 'tags',
    ];

    protected function casts(): array
    {
        return [
            'direction' => TradeDirection::class,
            'status' => TradeStatus::class,
            'source' => TradeSource::class,
            'volume' => 'decimal:4',
            'open_price' => 'decimal:8',
            'close_price' => 'decimal:8',
            'stop_loss' => 'decimal:8',
            'take_profit' => 'decimal:8',
            'commission' => 'decimal:2',
            'swap' => 'decimal:2',
            'profit' => 'decimal:2',
            'net_profit' => 'decimal:2',
            'risk_amount' => 'decimal:2',
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'rating' => 'integer',
            'tags' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Trade $trade) {
            $trade->symbol = strtoupper((string) $trade->symbol);
            $trade->net_profit = self::calculateNetProfit($trade->profit, $trade->commission, $trade->swap);
        });
    }

    public static function calculateNetProfit(string|int|null $profit, string|int|null $commission, string|int|null $swap): string
    {
        return Decimal::add($profit, $commission, $swap);
    }

    public function tenantRelations(): array
    {
        return [
            'trading_account_id' => TradingAccount::class,
            'trading_strategy_id' => TradingStrategy::class,
            'trading_session_id' => TradingSession::class,
        ];
    }

    public function tradingAccount(): BelongsTo
    {
        return $this->belongsTo(TradingAccount::class);
    }

    public function strategy(): BelongsTo
    {
        return $this->belongsTo(TradingStrategy::class, 'trading_strategy_id');
    }

    public function tradingSession(): BelongsTo
    {
        return $this->belongsTo(TradingSession::class);
    }

    public function screenshots(): HasMany
    {
        return $this->hasMany(TradeScreenshot::class);
    }

    public function notes(): HasMany
    {
        return $this->hasMany(TradingNote::class);
    }

    public function scopeClosed(Builder $query): Builder
    {
        return $query->where('status', TradeStatus::Closed->value);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', TradeStatus::Open->value);
    }

    public function isWin(): bool
    {
        return $this->status === TradeStatus::Closed && Decimal::compare($this->net_profit, '0') > 0;
    }
}
