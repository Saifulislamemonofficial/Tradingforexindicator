<?php

namespace App\Models;

use App\Enums\MarketSession;
use App\Models\Concerns\BelongsToUser;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A trader's working session (plan, review, mindset).
 */
class TradingSession extends Model
{
    use BelongsToUser, HasFactory, HasPublicId;

    protected $fillable = [
        'trading_account_id', 'session_date', 'market_session', 'started_at', 'ended_at',
        'pre_session_plan', 'post_session_review', 'mood_before', 'mood_after', 'discipline_rating',
    ];

    protected function casts(): array
    {
        return [
            'session_date' => 'date',
            'market_session' => MarketSession::class,
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'mood_before' => 'integer',
            'mood_after' => 'integer',
            'discipline_rating' => 'integer',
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

    public function trades(): HasMany
    {
        return $this->hasMany(Trade::class);
    }

    public function notes(): HasMany
    {
        return $this->hasMany(TradingNote::class);
    }
}
