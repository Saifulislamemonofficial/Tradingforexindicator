<?php

namespace App\Services\Analytics;

use App\Models\Trade;
use App\Models\TradingStrategy;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Strategy-wise results: trades, win rate, profit factor, net P/L and
 * average R per strategy, from the same trade selection as the dashboard
 * (closed trades, one account currency at a time).
 */
class StrategyAnalytics
{
    public function __construct(private readonly PerformanceAnalytics $performance) {}

    /**
     * Every strategy of the user (active, archived, and deleted ones that
     * still have trades in the selection) plus a "No strategy" row.
     *
     * @return array{currency: string, currencies: list<string>, rows: list<array<string, mixed>>, total: int}
     */
    public function summary(User $user, PerformanceFilters $filters): array
    {
        $selection = $this->performance->selection($user, new PerformanceFilters(
            account: $filters->account, from: $filters->from, to: $filters->to, currency: $filters->currency,
        ));
        /** @var Collection<int, Trade> $trades */
        $trades = $selection['trades'];

        $stats = [];
        foreach ($trades as $trade) {
            $key = $trade->trading_strategy_id ?? 0;
            $stats[$key] ??= new TradeStats;
            $stats[$key]->add($trade->net_profit, $trade->r_multiple);
        }

        $strategies = TradingStrategy::query()->ownedBy($user)
            ->where(fn ($q) => $q->whereNull('deleted_at')->orWhereIn('id', array_keys($stats)))
            ->withTrashed()
            ->orderByRaw('deleted_at is not null')->orderByDesc('is_active')->orderBy('name')
            ->get();

        $rows = $strategies->map(fn (TradingStrategy $s) => [
            'strategy' => $s,
            'name' => $s->name,
        ] + ($stats[$s->id] ?? new TradeStats)->toArray())->all();

        if (isset($stats[0])) {
            $rows[] = ['strategy' => null, 'name' => 'No strategy'] + $stats[0]->toArray();
        }

        return [
            'currency' => $selection['currency'],
            'currencies' => $selection['currencies'],
            'rows' => $rows,
            'total' => $trades->count(),
        ];
    }
}
