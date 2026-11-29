<?php

namespace App\Services\Brokers\Connectors;

use App\Enums\ConnectionStatus;
use App\Models\TradingAccount;
use App\Services\Brokers\Contracts\BrokerConnector;

abstract class AbstractConnector implements BrokerConnector
{
    public function label(): string
    {
        return $this->type()->label();
    }

    public function isEnabled(): bool
    {
        return true;
    }

    public function supports(TradingAccount $account): bool
    {
        $broker = $account->broker;

        return $broker !== null
            && $broker->supportsConnector($this->type())
            && in_array($this->type(), $account->platform->connectors(), true);
    }

    public function status(TradingAccount $account): ConnectionStatus
    {
        return $account->connection_status ?? ConnectionStatus::Manual;
    }
}
