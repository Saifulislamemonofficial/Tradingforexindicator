<?php

namespace App\Livewire\Pages\Accounts;

use App\Enums\AccountType;
use App\Enums\ConnectionStatus;
use App\Enums\Platform;
use App\Models\Broker;
use App\Services\Brokers\ConnectorRegistry;
use App\Services\Brokers\Contracts\BrokerConnector;

/**
 * Shared option lists for the create/edit account form. The connector list
 * is recalculated whenever broker or platform changes.
 */
trait ManagesAccountForm
{
    public function updatedFormBrokerId(): void
    {
        $this->resetConnector();
    }

    public function updatedFormPlatform(): void
    {
        $this->resetConnector();
    }

    /**
     * After a broker/platform change, select the primary connector for the
     * new combination (MT5 bridge where available, otherwise CSV).
     */
    private function resetConnector(): void
    {
        $available = array_map(fn ($c) => $c->type()->value, $this->availableConnectors());
        $this->form->connector = $available[0] ?? 'csv';
    }

    /**
     * @return list<BrokerConnector>
     */
    private function availableConnectors(): array
    {
        $broker = Broker::find($this->form->broker_id);
        $platform = Platform::tryFrom($this->form->platform);

        return $broker && $platform ? app(ConnectorRegistry::class)->availableFor($broker, $platform) : [];
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(): array
    {
        $account = $this->form->account;

        return [
            'brokers' => Broker::query()->active()->get(),
            'platforms' => Platform::cases(),
            'connectors' => $this->availableConnectors(),
            'accountTypes' => AccountType::cases(),
            'currencies' => config('tradepilot.currencies'),
            'bridgeTypes' => config('tradepilot.mt5_bridge.types'),
            'balancesLocked' => $account !== null && $account->isAutomatic() && $account->connection_status === ConnectionStatus::Connected,
            'exnessApiDisabled' => ! config('tradepilot.connectors.exness_api.enabled'),
        ];
    }
}
