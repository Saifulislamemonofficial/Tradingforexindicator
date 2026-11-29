<?php

namespace App\Models;

use App\Enums\NoteType;
use App\Models\Concerns\BelongsToUser;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class TradingNote extends Model
{
    use BelongsToUser, HasFactory, HasPublicId, SoftDeletes;

    protected $fillable = ['trade_id', 'trading_session_id', 'type', 'title', 'body', 'is_pinned'];

    protected function casts(): array
    {
        return ['type' => NoteType::class, 'is_pinned' => 'boolean'];
    }

    public function tenantRelations(): array
    {
        return [
            'trade_id' => Trade::class,
            'trading_session_id' => TradingSession::class,
        ];
    }

    public function trade(): BelongsTo
    {
        return $this->belongsTo(Trade::class);
    }

    public function tradingSession(): BelongsTo
    {
        return $this->belongsTo(TradingSession::class);
    }
}
