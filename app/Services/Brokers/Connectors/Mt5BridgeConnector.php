<?php

namespace App\Services\Brokers\Connectors;

use App\Enums\ConnectionStatus;
use App\Enums\ConnectorType;
use App\Models\TradingAccount;
use App\Services\Brokers\Data\ConnectionResult;
use App\Services\Brokers\Data\ConnectorCapabilities;

/**
 * Reusable read-only MT5 integration for every MT5 broker (Exness, XM,
 * others). The bridge (Python MetaTrader5 package or an MQL5 EA) runs beside
 * the trader's logged-in terminal and pushes data with a per-account token.
 * The broker password never reaches TradePilot.
 */
class Mt5BridgeConnector extends AbstractConnector
{
    public function type(): ConnectorType
    {
        return ConnectorType::Mt5;
    }

    public function capabilities(): ConnectorCapabilities
    {
        return new ConnectorCapabilities(automatic: true, push: true, balanceAndEquity: true, tradeHistory: true, openPositions: true);
    }

    public function connect(TradingAccount $account): ConnectionResult
    {
        $token = $account->issueSyncToken();

        $account->forceFill([
            'connection_status' => ConnectionStatus::Pending,
            'disconnected_at' => null,
            'last_sync_error' => null,
        ])->save();

        return new ConnectionResult(
            status: ConnectionStatus::Pending,
            message: 'Bridge token created. Copy it now: it will not be shown again.',
            plainToken: $token,
            instructions: [
                'Open MetaTrader 5 and log in to account '.$account->account_number.' on '.($account->server ?: 'your broker server').'.',
                'Open "Sync & import" for this account and install the TradePilot bridge (Python service or MQL5 Expert Advisor).',
                'Paste this token into the bridge settings. Do not enter your broker password anywhere in TradePilot.',
                'The bridge only reads balance, equity and trade history. It cannot place or close trades.',
            ],
        );
    }

    public function disconnect(TradingAccount $account): void
    {
        $account->forceFill([
            'sync_token_hash' => null,
            'sync_token_issued_at' => null,
            'connection_status' => ConnectionStatus::Disconnected,
            'disconnected_at' => now(),
        ])->save();
    }
}
