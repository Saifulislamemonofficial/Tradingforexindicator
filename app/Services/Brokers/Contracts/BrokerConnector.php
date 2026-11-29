<?php

namespace App\Services\Brokers\Contracts;

use App\Enums\ConnectionStatus;
use App\Enums\ConnectorType;
use App\Models\TradingAccount;
use App\Services\Brokers\Data\ConnectionResult;
use App\Services\Brokers\Data\ConnectorCapabilities;

/**
 * Contract every broker data source implements (MT5 bridge, CSV import,
 * optional Exness proprietary API, future brokers).
 *
 * Rules that every implementation must follow:
 *  - READ-ONLY. There are deliberately no methods to place, modify or close
 *    orders, and implementations must never add any.
 *  - Never ask for, receive or store a broker trading password. Credentials,
 *    if any, live outside Laravel (e.g. in the MT5 bridge on the trader's
 *    machine) or are revocable read-only tokens stored only as hashes.
 *  - Never assume one broker's proprietary API works for another broker or
 *    for an MT5 account that did not opt in.
 */
interface BrokerConnector
{
    public function type(): ConnectorType;

    public function label(): string;

    public function capabilities(): ConnectorCapabilities;

    /**
     * Whether this connector is switched on for the application.
     */
    public function isEnabled(): bool;

    /**
     * Whether this connector can serve the given account (broker, platform).
     */
    public function supports(TradingAccount $account): bool;

    /**
     * Establish (or prepare) the read-only connection. For push connectors
     * such as the MT5 bridge this issues a one-time credential.
     */
    public function connect(TradingAccount $account): ConnectionResult;

    /**
     * Revoke access. Must keep all stored history intact.
     */
    public function disconnect(TradingAccount $account): void;

    public function status(TradingAccount $account): ConnectionStatus;
}
