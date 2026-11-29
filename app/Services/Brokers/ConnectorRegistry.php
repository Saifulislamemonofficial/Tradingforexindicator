<?php

namespace App\Services\Brokers;

use App\Enums\ConnectorType;
use App\Enums\Platform;
use App\Models\Broker;
use App\Models\TradingAccount;
use App\Services\Brokers\Connectors\CsvImportConnector;
use App\Services\Brokers\Connectors\ExnessApiConnector;
use App\Services\Brokers\Connectors\Mt5BridgeConnector;
use App\Services\Brokers\Contracts\BrokerConnector;
use App\Services\Brokers\Exceptions\ConnectorUnavailableException;

/**
 * Resolves the BrokerConnector for an account. New integrations register
 * here (or via the container) without touching account management code.
 */
class ConnectorRegistry
{
    /** @var array<string, BrokerConnector> */
    private array $connectors = [];

    public function __construct(Mt5BridgeConnector $mt5, CsvImportConnector $csv, ExnessApiConnector $exness)
    {
        foreach ([$mt5, $csv, $exness] as $connector) {
            $this->register($connector);
        }
    }

    public function register(BrokerConnector $connector): void
    {
        $this->connectors[$connector->type()->value] = $connector;
    }

    public function get(ConnectorType $type): BrokerConnector
    {
        return $this->connectors[$type->value]
            ?? throw new ConnectorUnavailableException("No connector registered for [{$type->value}].");
    }

    public function for(TradingAccount $account): BrokerConnector
    {
        $connector = $this->get($account->connector);

        if (! $connector->isEnabled() || ! $connector->supports($account)) {
            throw new ConnectorUnavailableException("{$connector->label()} is not available for this account.");
        }

        return $connector;
    }

    /**
     * Connectors a user may pick for a broker + platform combination.
     *
     * @return list<BrokerConnector>
     */
    public function availableFor(Broker $broker, Platform $platform): array
    {
        return array_values(array_filter(
            $this->connectors,
            fn (BrokerConnector $c) => $c->isEnabled()
                && $broker->supportsConnector($c->type())
                && in_array($c->type(), $platform->connectors(), true),
        ));
    }

    /**
     * @return array<string, BrokerConnector>
     */
    public function all(): array
    {
        return $this->connectors;
    }
}
