<?php

namespace App\Livewire\Pages;

use App\Models\Broker;
use App\Models\Trade;
use App\Models\TradingAccount;
use App\Models\TradingStrategy;
use App\Services\Analytics\KpiTiles;
use App\Services\Analytics\MarketSession;
use App\Services\Analytics\PerformanceAnalytics;
use App\Services\Analytics\PerformanceFilters;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Performance dashboard. Every number comes from PerformanceAnalytics,
 * which reads the authenticated user's own closed trades.
 */
#[Layout('components.layouts.app')]
#[Title('Dashboard')]
class Dashboard extends Component
{
    #[Url(except: '')]
    public string $broker = '';

    #[Url(except: '')]
    public string $account = '';

    #[Url(except: '')]
    public string $from = '';

    #[Url(except: '')]
    public string $to = '';

    #[Url(except: '')]
    public string $symbol = '';

    #[Url(except: '')]
    public string $session = '';

    #[Url(except: '')]
    public string $strategy = '';

    #[Url(except: '')]
    public string $currency = '';

    public function clearFilters(): void
    {
        $this->reset('broker', 'account', 'from', 'to', 'symbol', 'session', 'strategy', 'currency');
    }

    public function filters(): PerformanceFilters
    {
        $date = fn (string $v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;

        return new PerformanceFilters(
            brokerId: ctype_digit($this->broker) ? (int) $this->broker : null,
            account: $this->account ?: null,
            from: $date($this->from),
            to: $date($this->to),
            symbol: $this->symbol ?: null,
            session: $this->session ?: null,
            strategy: $this->strategy ?: null,
            currency: preg_match('/^[A-Z]{3}$/', $this->currency) ? $this->currency : null,
        );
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

    /**
     * KPI tiles from the report metrics. Null values render the empty state.
     *
     * @return list<array<string, mixed>>
     */
    public function stats(array $report): array
    {
        return KpiTiles::fromReport($report);
    }

    public function render(PerformanceAnalytics $analytics)
    {
        $user = Auth::user();
        $report = $analytics->report($user, $this->filters());

        return view('livewire.pages.dashboard', [
            'report' => $report,
            'stats' => $this->stats($report),
            'brokers' => $this->brokers(),
            'accountCount' => TradingAccount::query()->count(),
            'tradeCount' => Trade::query()->closed()->count(),
            'filterOptions' => [
                'brokers' => Broker::query()->whereIn('id', TradingAccount::query()->select('broker_id'))->orderBy('sort_order')->get(['id', 'name']),
                'accounts' => TradingAccount::query()->orderBy('name')->get(['id', 'public_id', 'name', 'currency']),
                'symbols' => $analytics->symbols($user),
                'sessions' => MarketSession::cases(),
                'strategies' => TradingStrategy::query()->orderBy('name')->get(['id', 'public_id', 'name']),
            ],
            'recentTrades' => Trade::query()->closed()->with('tradingAccount')->latest('closed_at')->limit(6)->get(),
        ]);
    }
}
