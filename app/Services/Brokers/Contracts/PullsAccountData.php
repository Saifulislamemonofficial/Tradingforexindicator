<?php

namespace App\Services\Brokers\Contracts;

use App\Models\TradingAccount;
use App\Services\Brokers\Data\AccountSnapshotData;
use App\Services\Brokers\Data\TradeData;
use DateTimeInterface;

/**
 * For connectors that fetch data from a remote API (e.g. a future official
 * broker API). Push-based connectors (MT5 bridge) and CSV do not implement it.
 */
interface PullsAccountData
{
    public function fetchSnapshot(TradingAccount $account): AccountSnapshotData;

    /**
     * @return iterable<TradeData>
     */
    public function fetchTrades(TradingAccount $account, ?DateTimeInterface $since = null): iterable;
}
