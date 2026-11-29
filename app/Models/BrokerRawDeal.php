<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A deal exactly as the MT5 terminal reported it. Never edited by users;
 * normalised trades are rebuilt from these rows.
 */
class BrokerRawDeal extends Model
{
    use BelongsToUser;

    public const TRADE_TYPES = ['buy', 'sell'];

    public const ENTRIES = ['in', 'out', 'inout', 'out_by', 'none'];

    public const TYPES = ['buy', 'sell', 'balance', 'credit', 'charge', 'correction', 'bonus', 'commission', 'other'];

    protected $fillable = [
        'trading_account_id', 'broker_sync_run_id', 'deal_ticket', 'order_ticket', 'position_id',
        'symbol', 'type', 'entry', 'volume', 'price', 'profit', 'commission', 'swap', 'fee',
        'stop_loss', 'take_profit', 'magic', 'comment', 'executed_at', 'payload',
    ];

    protected function casts(): array
    {
        return [
            'volume' => 'decimal:4',
            'price' => 'decimal:8',
            'profit' => 'decimal:2',
            'commission' => 'decimal:2',
            'swap' => 'decimal:2',
            'fee' => 'decimal:2',
            'stop_loss' => 'decimal:8',
            'take_profit' => 'decimal:8',
            'executed_at' => 'datetime',
            'payload' => 'array',
        ];
    }

    public function tenantRelations(): array
    {
        return ['trading_account_id' => TradingAccount::class];
    }

    public function tradingAccount(): BelongsTo
    {
        return $this->belongsTo(TradingAccount::class);
    }

    public function isTrade(): bool
    {
        return in_array($this->type, self::TRADE_TYPES, true) && $this->position_id !== null;
    }
}
