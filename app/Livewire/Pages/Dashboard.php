<?php

namespace App\Livewire\Pages;

use App\Models\Broker;
use App\Models\Trade;
use App\Models\TradingAccount;
use App\Models\TradingStrategy;
use App\Services\Analytics\MarketSession;
use App\Services\Analytics\PerformanceAnalytics;
use App\Services\Analytics\PerformanceFilters;
use App\Support\Money;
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
        $m = $report['metrics'];
        $cur = $report['currency'];
        $money = fn (?string $v, bool $signed = false) => $v === null ? null : Money::format($v, $cur, signed: $signed);
        $has = $m['total'] > 0;

        return [
            ['label' => 'Net profit', 'value' => $has ? $money($m['net_profit'], true) : null, 'icon' => 'scale', 'hint' => $has ? "{$m['total']} closed trades" : null, 'empty' => 'No closed trades in this selection'],
            ['label' => 'Win rate', 'value' => $m['win_rate'] !== null ? $m['win_rate'].'%' : null, 'icon' => 'arrow-trending-up', 'hint' => $has ? "{$m['wins']} W · {$m['losses']} L · {$m['breakeven']} BE" : null, 'empty' => 'Wins ÷ closed trades'],
            ['label' => 'Profit factor', 'value' => $m['profit_factor'], 'icon' => 'chart-bar', 'hint' => 'Gross profit ÷ gross loss', 'empty' => $has ? 'No losing trades yet' : 'Gross profit ÷ gross loss'],
            ['label' => 'Max drawdown', 'value' => $has ? $money($m['max_drawdown']) : null, 'icon' => 'arrow-trending-down', 'hint' => $has ? $m['max_drawdown_percent'].'% from peak' : null, 'empty' => 'Peak-to-trough fall of trading equity'],
            ['label' => 'Average R', 'value' => $m['average_r'] !== null ? $m['average_r'].'R' : null, 'icon' => 'scale', 'hint' => $m['r_count'] ? "{$m['r_count']} trades with a stop loss" : null, 'empty' => 'Needs trades with an initial risk'],
            ['label' => 'Average win', 'value' => $money($m['average_win'], true), 'icon' => 'arrow-trending-up', 'hint' => $has ? 'Gross profit '.$money($m['gross_profit']) : null, 'empty' => 'No winning trades'],
            ['label' => 'Average loss', 'value' => $money($m['average_loss'], true), 'icon' => 'arrow-trending-down', 'hint' => $has ? 'Gross loss '.$money($m['gross_loss']) : null, 'empty' => 'No losing trades'],
            ['label' => 'Current equity', 'value' => $money($report['current_equity']), 'icon' => 'wallet', 'hint' => 'Latest account equity ('.$report['accounts']->count().' '.str('account')->plural($report['accounts']->count()).')', 'empty' => 'No accounts in this selection'],
        ];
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
