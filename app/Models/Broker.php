<?php

namespace App\Models;

use App\Enums\ConnectorType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Global broker catalogue. Not tenant data: readable by every user,
 * writable only by administrators (BrokerPolicy).
 */
class Broker extends Model
{
    use HasFactory;

    protected $fillable = [
        'slug', 'name', 'website', 'supports_mt5', 'supports_proprietary_api',
        'supports_csv', 'is_active', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'supports_mt5' => 'boolean',
            'supports_proprietary_api' => 'boolean',
            'supports_csv' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Accounts at this broker. TradingAccount's tenant scope still applies,
     * so this only ever returns the authenticated user's accounts.
     */
    public function tradingAccounts(): HasMany
    {
        return $this->hasMany(TradingAccount::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('sort_order');
    }

    /**
     * @return list<ConnectorType>
     */
    public function connectors(): array
    {
        return array_values(array_filter([
            $this->supports_mt5 ? ConnectorType::Mt5 : null,
            $this->supports_proprietary_api ? ConnectorType::ExnessApi : null,
            $this->supports_csv ? ConnectorType::Csv : null,
        ]));
    }

    public function supportsConnector(ConnectorType $connector): bool
    {
        return in_array($connector, $this->connectors(), true);
    }
}
