<?php

namespace App\Models;

use App\Enums\AssetClass;
use App\Enums\TradeDirection;
use App\Enums\TradeSource;
use App\Enums\TradeStatus;
use App\Enums\TradingMistake;
use App\Exceptions\TenantViolationException;
use App\Models\Concerns\BelongsToUser;
use App\Models\Concerns\HasPublicId;
use App\Support\Decimal;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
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
        'instrument_id', 'asset_class', 'conversion_rate', 'pips', 'entry_reason', 'exit_reason',
        'mistakes', 'lessons_learned', 'personal_notes', 'closed_volume',
        'emotion_after', 'confidence', 'followed_plan', 'mistake_tags',
    ];

    /** Emotional states offered in the journal (before entry and after exit). */
    public const EMOTIONS = ['calm', 'confident', 'focused', 'neutral', 'anxious', 'fearful', 'greedy', 'impatient', 'frustrated', 'revenge', 'euphoric', 'bored'];

    protected function casts(): array
    {
        return [
            'direction' => TradeDirection::class,
            'status' => TradeStatus::class,
            'source' => TradeSource::class,
            'volume' => 'decimal:4',
            'closed_volume' => 'decimal:4',
            'open_price' => 'decimal:8',
            'close_price' => 'decimal:8',
            'stop_loss' => 'decimal:8',
            'take_profit' => 'decimal:8',
            'commission' => 'decimal:2',
            'swap' => 'decimal:2',
            'profit' => 'decimal:2',
            'net_profit' => 'decimal:2',
            'risk_amount' => 'decimal:2',
            'r_multiple' => 'decimal:2',
            'pips' => 'decimal:2',
            'conversion_rate' => 'decimal:10',
            'asset_class' => AssetClass::class,
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'rating' => 'integer',
            'tags' => 'array',
            'confidence' => 'integer',
            'followed_plan' => 'boolean',
            'mistake_tags' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Trade $trade) {
            $trade->symbol = strtoupper((string) $trade->symbol);

            // Instruments are global or the owner's own override, never another user's.
            if ($trade->instrument_id !== null && $trade->isDirty('instrument_id')) {
                $owner = Instrument::query()->whereKey($trade->instrument_id)->value('user_id');
                $exists = Instrument::query()->whereKey($trade->instrument_id)->exists();
                if (! $exists || ($owner !== null && (int) $owner !== (int) $trade->user_id)) {
                    throw new TenantViolationException('Trade cannot use another user\'s instrument.');
                }
            }
            $trade->net_profit = self::calculateNetProfit($trade->profit, $trade->commission, $trade->swap);
            $trade->r_multiple = $trade->status === TradeStatus::Closed
                ? self::calculateRMultiple($trade->net_profit, $trade->risk_amount)
                : null;
        });
    }

    public static function calculateNetProfit(string|int|null $profit, string|int|null $commission, string|int|null $swap): string
    {
        return Decimal::add($profit, $commission, $swap);
    }

    /**
     * net ÷ initial risk, 2 dp half up; null when risk is missing or zero.
     */
    public static function calculateRMultiple(string|int|null $netProfit, string|int|null $riskAmount): ?string
    {
        if ($netProfit === null || $riskAmount === null || $riskAmount === '') {
            return null;
        }

        $risk = BigDecimal::of((string) $riskAmount)->abs();

        return $risk->isPositive()
            ? (string) BigDecimal::of((string) $netProfit)->dividedBy($risk, 2, RoundingMode::HALF_UP)
            : null;
    }

    public function broker(): ?Broker
    {
        return $this->tradingAccount?->broker;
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

    public function instrument(): BelongsTo
    {
        return $this->belongsTo(Instrument::class);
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

    /**
     * Whether any psychology field has been filled in.
     */
    public function hasPsychology(): bool
    {
        return $this->emotion !== null || $this->emotion_after !== null || $this->confidence !== null
            || $this->followed_plan !== null || ! empty($this->mistake_tags);
    }

    /**
     * Mistake tags as enums, unknown values dropped.
     *
     * @return list<TradingMistake>
     */
    public function mistakeList(): array
    {
        return array_values(array_filter(array_map(fn ($v) => TradingMistake::tryFrom((string) $v), $this->mistake_tags ?? [])));
    }

    public function isWin(): bool
    {
        return $this->status === TradeStatus::Closed && Decimal::compare($this->net_profit, '0') > 0;
    }
}
