<?php

namespace App\Services\Brokers\Connectors;

use App\Enums\ConnectionStatus;
use App\Enums\ConnectorType;
use App\Models\TradingAccount;
use App\Services\Brokers\Data\ConnectionResult;
use App\Services\Brokers\Data\ConnectorCapabilities;

/**
 * Manual statement import. Works for every broker and platform (including
 * MT4). There is no remote connection; the importer arrives in a later phase.
 */
class CsvImportConnector extends AbstractConnector
{
    public function type(): ConnectorType
    {
        return ConnectorType::Csv;
    }

    public function capabilities(): ConnectorCapabilities
    {
        return new ConnectorCapabilities(automatic: false, push: false, balanceAndEquity: false, tradeHistory: true, openPositions: false);
    }

    public function connect(TradingAccount $account): ConnectionResult
    {
        $account->forceFill(['connection_status' => ConnectionStatus::Manual, 'disconnected_at' => null])->save();

        return new ConnectionResult(ConnectionStatus::Manual, 'This account is updated by CSV import and manual balance edits.');
    }

    public function disconnect(TradingAccount $account): void
    {
        $account->forceFill(['connection_status' => ConnectionStatus::Disconnected, 'disconnected_at' => now()])->save();
    }
}
