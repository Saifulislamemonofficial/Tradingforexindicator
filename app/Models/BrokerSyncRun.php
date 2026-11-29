<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One sync batch (MT5 bridge push or CSV import) with counts and warnings.
 * This is the per-account sync/error log shown in the UI.
 */
class BrokerSyncRun extends Model
{
    use BelongsToUser, HasPublicId;

    public const STATUS_RUNNING = 'running';

    public const STATUS_SUCCESS = 'success';

    public const STATUS_PARTIAL = 'partial';

    public const STATUS_FAILED = 'failed';

    protected $attributes = ['received' => 0, 'created' => 0, 'updated' => 0, 'skipped' => 0];

    protected $fillable = [
        'trading_account_id', 'source', 'trigger', 'status', 'received', 'created', 'updated',
        'skipped', 'warnings', 'message', 'started_at', 'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'warnings' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'received' => 'integer',
            'created' => 'integer',
            'updated' => 'integer',
            'skipped' => 'integer',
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

    public function rawDeals(): HasMany
    {
        return $this->hasMany(BrokerRawDeal::class);
    }

    public function importRows(): HasMany
    {
        return $this->hasMany(BrokerImportRow::class);
    }

    public function addWarning(string $warning): void
    {
        $warnings = $this->warnings ?? [];
        if (count($warnings) < 100 && ! in_array($warning, $warnings, true)) {
            $warnings[] = $warning;
        }
        $this->warnings = $warnings;
    }

    public function statusColor(): string
    {
        return match ($this->status) {
            self::STATUS_SUCCESS => 'profit',
            self::STATUS_PARTIAL => 'amber',
            self::STATUS_FAILED => 'loss',
            default => 'slate',
        };
    }
}
