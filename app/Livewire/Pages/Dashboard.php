<?php

namespace App\Livewire\Pages;

use App\Models\Trade;
use App\Models\TradingAccount;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Dashboard shell.
 *
 * KPIs stay null (empty state) until the analytics phase introduces a
 * tested metrics service. Later phases will
 * populate these from a DashboardMetrics service that aggregates the
 * authenticated user's own database records. No placeholder numbers.
 */
#[Layout('components.layouts.app')]
#[Title('Dashboard')]
class Dashboard extends Component
{
    /**
     * @return array<int, array{label: string, value: ?string, icon: string, empty: string}>
     */
    public function stats(): array
    {
        return [
            ['label' => 'Net P&L', 'value' => null, 'icon' => 'scale', 'empty' => 'Connect an account to see results'],
            ['label' => 'Win rate', 'value' => null, 'icon' => 'arrow-trending-up', 'empty' => 'Calculated from closed trades'],
            ['label' => 'Profit factor', 'value' => null, 'icon' => 'chart-bar', 'empty' => 'Gross profit / gross loss'],
            ['label' => 'Max drawdown', 'value' => null, 'icon' => 'arrow-trending-down', 'empty' => 'Based on equity history'],
        ];
    }

    /**
     * Broker integration overview, read from config/tradepilot.php.
     *
     * @return array<int, array{name: string, connectors: array<int, array{key: string, label: string, optional: bool}>}>
     */
    public function brokers(): array
    {
        $connectors = config('tradepilot.connectors');

        return collect(config('tradepilot.brokers'))
            ->map(fn (array $broker) => [
                'name' => $broker['name'],
                'connectors' => array_map(fn (string $key) => [
                    'key' => $key,
                    'label' => $connectors[$key]['label'],
                    'optional' => (bool) ($connectors[$key]['optional'] ?? false),
                ], $broker['connectors']),
            ])
            ->values()
            ->all();
    }

    public function render()
    {
        return view('livewire.pages.dashboard', [
            'stats' => $this->stats(),
            'brokers' => $this->brokers(),
            // Plain counts of the authenticated user's own records (tenant-scoped).
            'accountCount' => TradingAccount::query()->count(),
            'tradeCount' => Trade::query()->count(),
        ]);
    }
}
