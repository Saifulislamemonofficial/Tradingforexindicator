<?php

namespace App\Models;

use App\Enums\Timeframe;
use App\Models\Concerns\BelongsToUser;
use App\Services\MarketAnalysis\Candle;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One OHLC bar of a user's price series (see MarketDataService).
 */
class MarketCandle extends Model
{
    use BelongsToUser;

    protected $fillable = [
        'trading_account_id', 'symbol', 'timeframe', 'opened_at', 'open', 'high', 'low', 'close', 'tick_volume', 'source',
    ];

    protected function casts(): array
    {
        return [
            'timeframe' => Timeframe::class,
            'opened_at' => 'immutable_datetime',
            'open' => 'decimal:8',
            'high' => 'decimal:8',
            'low' => 'decimal:8',
            'close' => 'decimal:8',
            'tick_volume' => 'integer',
        ];
    }

    /**
     * @return array<string, class-string<Model>>
     */
    public function tenantRelations(): array
    {
        return ['trading_account_id' => TradingAccount::class];
    }

    public function tradingAccount(): BelongsTo
    {
        return $this->belongsTo(TradingAccount::class);
    }

    public function toCandle(): Candle
    {
        return new Candle($this->opened_at->getTimestamp(), (float) $this->open, (float) $this->high, (float) $this->low, (float) $this->close, (int) $this->tick_volume);
    }
}
