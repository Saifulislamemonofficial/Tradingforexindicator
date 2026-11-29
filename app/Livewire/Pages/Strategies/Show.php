<?php

namespace App\Livewire\Pages\Strategies;

use App\Livewire\Concerns\WithPeriodFilters;
use App\Models\Trade;
use App\Models\TradingStrategy;
use App\Services\Analytics\KpiTiles;
use App\Services\Analytics\PerformanceAnalytics;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * One strategy: its rules and its performance (same calculations as the
 * dashboard, filtered to this strategy).
 */
#[Layout('components.layouts.app')]
#[Title('Strategy')]
class Show extends Component
{
    use WithPeriodFilters;

    public TradingStrategy $strategy;

    public function mount(TradingStrategy $strategy): void
    {
        $this->authorize('view', $strategy);
        $this->strategy = $strategy;
    }

    public function render(PerformanceAnalytics $analytics)
    {
        $report = $analytics->report(Auth::user(), $this->periodFilters($this->strategy->public_id));
        $accountIds = $report['accounts']->pluck('id');

        return view('livewire.pages.strategies.show', [
            'report' => $report,
            'stats' => KpiTiles::fromReport($report),
            'cur' => $report['currency'],
            'currencies' => $report['currencies'],
            'accounts' => $this->accountOptions(),
            'recentTrades' => Trade::query()->closed()
                ->where('trading_strategy_id', $this->strategy->id)
                ->whereIn('trading_account_id', $accountIds)
                ->with('tradingAccount')->latest('closed_at')->limit(8)->get(),
        ]);
    }
}
