<?php

namespace App\Models;

use App\Enums\AccountType;
use App\Enums\ConnectionStatus;
use App\Enums\ConnectorType;
use App\Enums\Platform;
use App\Models\Concerns\BelongsToUser;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * A broker account. Read-only integration: TradePilot never stores the
 * broker trading password. The bridge authenticates with a sync token that
 * is shown once and stored only as a SHA-256 hash.
 */
class TradingAccount extends Model
{
    use BelongsToUser, HasFactory, HasPublicId, SoftDeletes;

    protected $fillable = [
        'broker_id', 'name', 'account_number', 'server', 'platform', 'connector', 'bridge_type',
        'account_type', 'currency', 'leverage', 'initial_balance', 'current_balance',
        'current_equity', 'is_active',
    ];

    protected $hidden = ['sync_token_hash'];

    protected function casts(): array
    {
        return [
            'connector' => ConnectorType::class,
            'platform' => Platform::class,
            'connection_status' => ConnectionStatus::class,
            'account_type' => AccountType::class,
            'initial_balance' => 'decimal:2',
            'current_balance' => 'decimal:2',
            'current_equity' => 'decimal:2',
            'leverage' => 'integer',
            'is_active' => 'boolean',
            'last_synced_at' => 'datetime',
            'sync_token_issued_at' => 'datetime',
            'connected_at' => 'datetime',
            'disconnected_at' => 'datetime',
            'sync_requested_at' => 'datetime',
            'last_heartbeat_at' => 'datetime',
            'market_watchlist' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (TradingAccount $account) {
            if ($account->getRawOriginal('connection_status') === null && ! $account->isDirty('connection_status')) {
                $account->connection_status = $account->connector === ConnectorType::Csv
                    ? ConnectionStatus::Manual
                    : ConnectionStatus::NotConnected;
            }
        });

        static::saving(function (TradingAccount $account) {
            $account->server ??= '';
            $account->currency = strtoupper((string) $account->currency);
            $account->platform ??= Platform::Mt5;

            // Platform rule: MT4 has no bridge, so only CSV import is allowed.
            if ($account->connector && ! in_array($account->connector, $account->platform->connectors(), true)) {
                throw new InvalidArgumentException(
                    "{$account->platform->label()} accounts cannot use the {$account->connector->value} connector."
                );
            }

            // Broker rule: a connector may only be used if the broker supports it
            // (e.g. the Exness proprietary API is never available to XM accounts).
            $broker = Broker::query()->find($account->broker_id);
            if ($broker && $account->connector && ! $broker->supportsConnector($account->connector)) {
                throw new InvalidArgumentException(
                    "{$broker->name} does not support the {$account->connector->value} connector."
                );
            }
        });
    }

    public function broker(): BelongsTo
    {
        return $this->belongsTo(Broker::class);
    }

    public function syncRuns(): HasMany
    {
        return $this->hasMany(BrokerSyncRun::class);
    }

    public function rawDeals(): HasMany
    {
        return $this->hasMany(BrokerRawDeal::class);
    }

    /**
     * True when the bridge has not reported within the configured window.
     */
    public function isBridgeStale(): bool
    {
        if ($this->connection_status !== ConnectionStatus::Connected) {
            return false;
        }

        $seen = $this->last_heartbeat_at ?? $this->last_synced_at;

        return $seen === null || $seen->lt(now()->subMinutes((int) config('tradepilot.mt5_bridge.stale_after_minutes', 15)));
    }

    public function trades(): HasMany
    {
        return $this->hasMany(Trade::class);
    }

    public function tradingSessions(): HasMany
    {
        return $this->hasMany(TradingSession::class);
    }

    public function riskSetting(): HasOne
    {
        return $this->hasOne(RiskSetting::class);
    }

    /**
     * Issue a new bridge sync token. Returns the plain token once; only its
     * hash is persisted.
     */
    public function issueSyncToken(): string
    {
        $plain = 'tp_'.Str::random(48);
        $this->forceFill(['sync_token_hash' => hash('sha256', $plain), 'sync_token_issued_at' => now()])->save();

        return $plain;
    }

    public function revokeSyncToken(): void
    {
        $this->forceFill(['sync_token_hash' => null, 'sync_token_issued_at' => null])->save();
    }

    public function hasSyncToken(): bool
    {
        return $this->sync_token_hash !== null;
    }

    public function isAutomatic(): bool
    {
        return $this->connector !== ConnectorType::Csv;
    }

    public static function findBySyncToken(string $plain): ?self
    {
        return static::query()->withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->where('sync_token_hash', hash('sha256', $plain))
            ->first();
    }
}
