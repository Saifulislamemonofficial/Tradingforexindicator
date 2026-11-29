<?php

namespace App\Livewire\Pages;

use App\Livewire\Concerns\WithPeriodFilters;
use App\Models\TradingStrategy;
use App\Services\Analytics\PerformanceAnalytics;
use App\Services\Analytics\PerformanceFilters;
use App\Services\Reports\ReportBuilder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Export centre: trade CSV, Excel and PDF performance reports for the
 * selected filters, plus a link to the import wizard.
 */
#[Layout('components.layouts.app')]
#[Title('Reports')]
class Reports extends Component
{
    use WithPeriodFilters;

    #[Url(except: '')]
    public string $symbol = '';

    #[Url(except: '')]
    public string $strategy = '';

    public function clearFilters(): void
    {
        $this->reset('account', 'from', 'to', 'currency', 'symbol', 'strategy');
    }

    public function render(PerformanceAnalytics $analytics, ReportBuilder $builder)
    {
        $user = Auth::user();
        $base = $this->periodFilters($this->strategy !== '' ? $this->strategy : null);
        $filters = new PerformanceFilters(
            account: $base->account, from: $base->from, to: $base->to,
            symbol: preg_match('/^[A-Za-z0-9._#\-]{1,30}$/', $this->symbol) ? $this->symbol : null,
            strategy: $base->strategy, currency: $base->currency,
        );
        $report = $analytics->report($user, $filters);
        $query = array_filter([
            'account' => $filters->account, 'from' => $filters->from, 'to' => $filters->to,
            'symbol' => $filters->symbol, 'strategy' => $filters->strategy, 'currency' => $report['currency'],
        ]);

        return view('livewire.pages.reports', [
            'report' => $report,
            'cur' => $report['currency'],
            'currencies' => $report['currencies'],
            'accounts' => $this->accountOptions(),
            'symbols' => $builder->symbols($user),
            'strategies' => TradingStrategy::query()->withTrashed()->orderBy('name')->get(['id', 'public_id', 'name', 'deleted_at']),
            'csvCount' => $builder->tradesQuery($user, $filters)->count(),
            'query' => $query,
            'csvQuery' => array_diff_key($query, ['currency' => true]) + ($this->currency !== '' ? ['currency' => $report['currency']] : []),
        ]);
    }
}
