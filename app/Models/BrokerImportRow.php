<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One CSV row exactly as uploaded, with the outcome of importing it.
 */
class BrokerImportRow extends Model
{
    use BelongsToUser;

    protected $fillable = ['trading_account_id', 'broker_sync_run_id', 'row_number', 'external_id', 'status', 'error', 'payload'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'row_number' => 'integer'];
    }

    public function tenantRelations(): array
    {
        return ['trading_account_id' => TradingAccount::class, 'broker_sync_run_id' => BrokerSyncRun::class];
    }

    public function syncRun(): BelongsTo
    {
        return $this->belongsTo(BrokerSyncRun::class, 'broker_sync_run_id');
    }
}
