<?php

namespace App\Services\Reports;

use App\Models\Trade;
use App\Models\TradingAccount;
use App\Models\TradingStrategy;
use App\Models\User;
use App\Services\Analytics\KpiTiles;
use App\Services\Analytics\PerformanceAnalytics;
use App\Services\Analytics\PerformanceFilters;
use App\Services\Analytics\PsychologyAnalytics;
use App\Services\Analytics\StrategyAnalytics;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Collects everything an export needs from the existing analytics, so the
 * CSV, Excel and PDF files show exactly the same numbers as the dashboard,
 * strategy and psychology pages.
 */
class ReportBuilder
{
    public function __construct(
        private readonly PerformanceAnalytics $performance,
        private readonly StrategyAnalytics $strategies,
        private readonly PsychologyAnalytics $psychology,
    ) {}

    /**
     * Performance report for one account currency (closed trades).
     *
     * @return array<string, mixed>
     */
    public function performance(User $user, PerformanceFilters $filters): array
    {
        $report = $this->performance->report($user, $filters);
        $selection = $this->performance->selection($user, $filters);
        $ids = $selection['trades']->pluck('id');

        $trades = Trade::query()->ownedBy($user)->whereIn('id', $ids)
            ->with(['tradingAccount.broker', 'strategy' => fn ($q) => $q->withTrashed()])
            ->orderBy('closed_at')->orderBy('id')->get();

        $sorted = $trades->sort(fn (Trade $a, Trade $b) => BigDecimal::of($a->net_profit)->compareTo($b->net_profit));

        return [
            'user' => $user,
            'generated_at' => CarbonImmutable::now($user->timezone ?: 'UTC'),
            'filters' => $this->describe($user, $filters),
            'report' => $report,
            'kpis' => KpiTiles::fromReport($report),
            'strategies' => $this->strategies->summary($user, $filters)['rows'],
            'psychology' => $this->psychology->report($user, $filters),
            'trades' => $trades,
            'best' => $sorted->reverse()->filter(fn (Trade $t) => BigDecimal::of($t->net_profit)->isPositive())->take(5)->values(),
            'worst' => $sorted->filter(fn (Trade $t) => BigDecimal::of($t->net_profit)->isNegative())->take(5)->values(),
        ];
    }

    /**
     * All matching trades (open and closed, every currency unless one is
     * chosen) for the CSV export, oldest first.
     */
    public function tradesQuery(User $user, PerformanceFilters $filters): Builder
    {
        $tz = $user->timezone ?: 'UTC';
        $day = fn (?string $d) => $d ? CarbonImmutable::createFromFormat('!Y-m-d', $d, $tz) : null;
        $from = $day($filters->from);
        $to = $day($filters->to);

        return Trade::query()->ownedBy($user)
            ->with(['tradingAccount.broker', 'strategy' => fn ($q) => $q->withTrashed()])
            ->when($filters->account, fn ($q) => $q->whereHas('tradingAccount', fn ($a) => $a->where('public_id', $filters->account)))
            ->when($filters->currency, fn ($q) => $q->whereHas('tradingAccount', fn ($a) => $a->where('currency', $filters->currency)))
            ->when($filters->symbol, fn ($q) => $q->where('symbol', $filters->symbol))
            ->when($filters->strategy, fn ($q) => $q->whereHas('strategy', fn ($s) => $s->withTrashed()->where('public_id', $filters->strategy)))
            // A date range selects closed trades by close time, like the dashboard.
            ->when($from, fn ($q) => $q->where('closed_at', '>=', $from->startOfDay()->utc()))
            ->when($to, fn ($q) => $q->where('closed_at', '<=', $to->endOfDay()->utc()))
            ->orderByRaw('closed_at is null')->orderBy('closed_at')->orderBy('opened_at')->orderBy('id');
    }

    /**
     * Human-readable filter summary for report headers.
     *
     * @return array<string, string>
     */
    public function describe(User $user, PerformanceFilters $filters): array
    {
        $account = $filters->account ? TradingAccount::query()->ownedBy($user)->where('public_id', $filters->account)->value('name') : null;
        $strategy = $filters->strategy ? TradingStrategy::query()->ownedBy($user)->withTrashed()->where('public_id', $filters->strategy)->value('name') : null;

        return array_filter([
            'Account' => $account ?? 'All accounts',
            'Period' => match (true) {
                $filters->from && $filters->to => "{$filters->from} to {$filters->to}",
                (bool) $filters->from => "From {$filters->from}",
                (bool) $filters->to => "Until {$filters->to}",
                default => 'All time',
            },
            'Symbol' => $filters->symbol,
            'Strategy' => $strategy,
            'Time zone' => $user->timezone ?: 'UTC',
        ]);
    }

    /**
     * @return Collection<int, string>
     */
    public function symbols(User $user): Collection
    {
        return collect($this->performance->symbols($user));
    }
}
