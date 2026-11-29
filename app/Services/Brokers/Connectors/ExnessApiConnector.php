<?php

namespace App\Services\Brokers\Connectors;

use App\Enums\ConnectionStatus;
use App\Enums\ConnectorType;
use App\Models\TradingAccount;
use App\Services\Brokers\Data\ConnectionResult;
use App\Services\Brokers\Data\ConnectorCapabilities;
use App\Services\Brokers\Exceptions\ConnectorUnavailableException;

/**
 * Optional Exness proprietary API connector, separate from MT5.
 *
 * Placeholder only: disabled until the official API integration is built
 * and verified. It never applies to non-Exness brokers, and an MT5 account
 * is never assumed to be able to use it.
 */
class ExnessApiConnector extends AbstractConnector
{
    public function type(): ConnectorType
    {
        return ConnectorType::ExnessApi;
    }

    public function isEnabled(): bool
    {
        return (bool) config('tradepilot.connectors.exness_api.enabled', false);
    }

    public function supports(TradingAccount $account): bool
    {
        return $account->broker?->slug === 'exness' && parent::supports($account);
    }

    public function capabilities(): ConnectorCapabilities
    {
        return new ConnectorCapabilities(automatic: true, push: false, balanceAndEquity: true, tradeHistory: true, openPositions: true);
    }

    public function connect(TradingAccount $account): ConnectionResult
    {
        throw new ConnectorUnavailableException('The Exness proprietary API connector is not available yet. Use the MT5 bridge or CSV import.');
    }

    public function disconnect(TradingAccount $account): void
    {
        $account->forceFill(['connection_status' => ConnectionStatus::Disconnected, 'disconnected_at' => now()])->save();
    }
}
