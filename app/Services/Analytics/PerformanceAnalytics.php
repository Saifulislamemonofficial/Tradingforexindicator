<?php

namespace App\Services\Analytics;

use App\Models\Trade;
use App\Models\TradingAccount;
use App\Models\TradingStrategy;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Builds the performance dashboard from the user's own closed trades.
 * Nothing is estimated: every number is derived from database records.
 *
 * Accounts in different currencies are never summed together: the report
 * covers the accounts of one currency at a time (selectable).
 *
 * Trading equity = starting balances + cumulative closed net P&L. Deposits
 * and withdrawals are not part of it, so the curve shows trading results.
 */
class PerformanceAnalytics
{
    private const TOP_SYMBOLS = 12;

    /**
     * @return array<string, mixed>
     */
    public function report(User $user, PerformanceFilters $filters): array
    {
        $tz = $user->timezone ?: 'UTC';
        $allAccounts = TradingAccount::query()->ownedBy($user)->with('broker')->orderBy('name')->get();
        $currencies = $allAccounts->pluck('currency')->unique()->sort()->values()->all();
        $currency = $this->currency($user, $allAccounts, $filters->currency);

        $accounts = $this->accounts($allAccounts, $filters, $currency);
        $trades = $this->trades($user, $accounts, $filters, $tz);

        $startingBalance = $this->startingBalance($user, $accounts, $filters, $tz);
        $stats = new TradeStats($startingBalance);

        $equityByDay = [];
        $drawdownByDay = [];
        $daily = [];
        $monthly = [];
        $groups = ['symbol' => [], 'broker' => [], 'session' => [], 'direction' => [], 'strategy' => []];

        $strategyNames = TradingStrategy::query()->ownedBy($user)->withTrashed()->pluck('name', 'id');

        // Largest symbols by trade count; the rest is folded into "Other".
        $symbolCounts = $trades->countBy('symbol')->sortDesc();
        $topSymbols = $symbolCounts->count() <= self::TOP_SYMBOLS
            ? $symbolCounts->keys()->all()
            : $symbolCounts->keys()->take(self::TOP_SYMBOLS - 1)->all();
        $topSymbols = array_flip($topSymbols);

        foreach ($trades as $trade) {
            $stats->add($trade->net_profit, $trade->r_multiple);

            $closedLocal = $trade->closed_at->setTimezone($tz);
            $day = $closedLocal->format('Y-m-d');
            $month = $closedLocal->format('Y-m');

            $equityByDay[$day] = $stats->equity();
            $drawdownByDay[$day] = $stats->currentDrawdownPercent();
            $daily[$day] = ($daily[$day] ?? BigDecimal::zero())->plus($trade->net_profit);
            $monthly[$month] ??= new TradeStats;
            $monthly[$month]->add($trade->net_profit, $trade->r_multiple);

            $account = $accounts->get($trade->trading_account_id);
            $keys = [
                'symbol' => isset($topSymbols[$trade->symbol]) ? $trade->symbol : 'Other',
                'broker' => $account?->broker?->name ?? 'Unknown',
                'session' => MarketSession::forTime($trade->opened_at)->value,
                'direction' => $trade->direction->value,
                'strategy' => $trade->trading_strategy_id ? ($strategyNames[$trade->trading_strategy_id] ?? 'Deleted strategy') : 'No strategy',
            ];
            foreach ($keys as $group => $key) {
                $groups[$group][$key] ??= new TradeStats;
                $groups[$group][$key]->add($trade->net_profit, $trade->r_multiple);
            }
        }

        ksort($monthly);

        return [
            'currency' => $currency,
            'currencies' => $currencies,
            'accounts' => $accounts->values(),
            'starting_balance' => (string) BigDecimal::of($startingBalance)->toScale(2, RoundingMode::HALF_UP),
            'current_equity' => $this->currentEquity($accounts),
            'metrics' => $stats->toArray() + ['trading_equity' => $stats->equity(), 'r_count' => $stats->rCount()],
            'charts' => [
                'equity' => $this->series($equityByDay),
                'drawdown' => $this->series($drawdownByDay),
                'daily' => $this->series(array_map(fn (BigDecimal $v) => (string) $v->toScale(2, RoundingMode::HALF_UP), $daily)),
                'monthly' => $this->series(array_map(fn (TradeStats $s) => $s->netProfit(), $monthly)),
                'win_rate' => [
                    'labels' => array_keys($monthly),
                    'values' => array_map(fn (TradeStats $s) => $s->winRate(), array_values($monthly)),
                    'trades' => array_map(fn (TradeStats $s) => $s->total, array_values($monthly)),
                ],
                'symbol' => $this->grouped($this->otherLast($this->sortByNet($groups['symbol']))),
                'broker' => $this->grouped($groups['broker']),
                'session' => $this->grouped($this->ordered($groups['session'], array_column(MarketSession::cases(), 'value')), fn ($k) => MarketSession::from($k)->shortLabel()),
                'direction' => $this->grouped($this->ordered($groups['direction'], ['buy', 'sell']), fn ($k) => ucfirst($k)),
                'strategy' => $this->grouped($this->sortByNet($groups['strategy'])),
            ],
            'broker_comparison' => $this->brokerComparison($user, $allAccounts, $filters, $currency, $tz),
        ];
    }

    /**
     * The currency, accounts and matching closed trades for a filter set, in
     * close order. Shared by the psychology and strategy reports so that every
     * page selects trades the same way.
     *
     * @param  list<string>  $extraColumns  additional trade columns to load
     * @return array{currency: string, currencies: list<string>, accounts: Collection<int, TradingAccount>, trades: Collection<int, Trade>, timezone: string}
     */
    public function selection(User $user, PerformanceFilters $filters, array $extraColumns = []): array
    {
        $tz = $user->timezone ?: 'UTC';
        $allAccounts = TradingAccount::query()->ownedBy($user)->with('broker')->orderBy('name')->get();
        $currency = $this->currency($user, $allAccounts, $filters->currency);
        $accounts = $this->accounts($allAccounts, $filters, $currency);

        return [
            'currency' => $currency,
            'currencies' => $allAccounts->pluck('currency')->unique()->sort()->values()->all(),
            'accounts' => $accounts,
            'trades' => $this->trades($user, $accounts, $filters, $tz, extraColumns: $extraColumns),
            'timezone' => $tz,
        ];
    }

    /**
     * Sorted list of symbols the user has closed trades in (filter options).
     *
     * @return list<string>
     */
    public function symbols(User $user): array
    {
        return Trade::query()->ownedBy($user)->closed()->distinct()->orderBy('symbol')->pluck('symbol')->all();
    }

    private function currency(User $user, Collection $accounts, ?string $requested): string
    {
        $currencies = $accounts->pluck('currency')->unique();
        if ($requested && $currencies->contains($requested)) {
            return $requested;
        }
        if ($currencies->contains($user->base_currency)) {
            return $user->base_currency;
        }

        return $accounts->countBy('currency')->sortDesc()->keys()->first() ?? ($user->base_currency ?: 'USD');
    }

    /**
     * @return Collection<int, TradingAccount> keyed by id
     */
    private function accounts(Collection $all, PerformanceFilters $filters, string $currency): Collection
    {
        return $all
            ->where('currency', $currency)
            ->when($filters->brokerId, fn ($c) => $c->where('broker_id', $filters->brokerId))
            ->when($filters->account, fn ($c) => $c->where('public_id', $filters->account))
            ->keyBy('id');
    }

    /**
     * @return Collection<int, Trade>
     */
    private function trades(User $user, Collection $accounts, PerformanceFilters $filters, string $tz, bool $beforeFrom = false, array $extraColumns = []): Collection
    {
        if ($accounts->isEmpty()) {
            return collect();
        }

        $from = $this->day($filters->from, $tz);
        $to = $this->day($filters->to, $tz);
        $strategyId = $filters->strategy
            ? TradingStrategy::query()->ownedBy($user)->withTrashed()->where('public_id', $filters->strategy)->value('id') ?? -1
            : null;

        $query = Trade::query()->ownedBy($user)->closed()
            ->whereIn('trading_account_id', $accounts->keys())
            ->whereNotNull('closed_at')
            ->when($filters->symbol, fn ($q) => $q->where('symbol', $filters->symbol))
            ->when($strategyId !== null, fn ($q) => $q->where('trading_strategy_id', $strategyId))
            ->select(array_values(array_unique([...['id', 'trading_account_id', 'trading_strategy_id', 'symbol', 'direction', 'opened_at', 'closed_at', 'net_profit', 'r_multiple'], ...$extraColumns])))
            ->orderBy('closed_at')->orderBy('id');

        if ($beforeFrom) {
            if ($from === null) {
                return collect();
            }
            $query->where('closed_at', '<', $from->startOfDay()->utc());
        } else {
            $query->when($from, fn ($q) => $q->where('closed_at', '>=', $from->startOfDay()->utc()))
                ->when($to, fn ($q) => $q->where('closed_at', '<=', $to->endOfDay()->utc()));
        }

        $session = MarketSession::tryFrom((string) $filters->session);

        return $query->get()
            ->when($session, fn ($c) => $c->filter(fn (Trade $t) => MarketSession::forTime($t->opened_at) === $session))
            ->values();
    }

    /**
     * Starting balances plus the net of matching trades closed before the
     * date range, so the curve continues from where it really stood.
     */
    private function startingBalance(User $user, Collection $accounts, PerformanceFilters $filters, string $tz): string
    {
        $balance = $accounts->reduce(fn (BigDecimal $c, TradingAccount $a) => $c->plus($a->initial_balance), BigDecimal::zero());

        foreach ($this->trades($user, $accounts, $filters, $tz, beforeFrom: true) as $trade) {
            $balance = $balance->plus($trade->net_profit);
        }

        return (string) $balance;
    }

    private function currentEquity(Collection $accounts): ?string
    {
        if ($accounts->isEmpty()) {
            return null;
        }

        return (string) $accounts->reduce(fn (BigDecimal $c, TradingAccount $a) => $c->plus($a->current_equity), BigDecimal::zero())
            ->toScale(2, RoundingMode::HALF_UP);
    }

    /**
     * Per-broker metrics side by side (e.g. Exness vs XM). Ignores the broker
     * filter; every other filter applies.
     *
     * @return list<array<string, mixed>>
     */
    private function brokerComparison(User $user, Collection $all, PerformanceFilters $filters, string $currency, string $tz): array
    {
        $accounts = $this->accounts($all, $filters->withoutBroker(), $currency);

        return $accounts->groupBy('broker_id')->map(function (Collection $brokerAccounts) use ($user, $filters, $tz) {
            $keyed = $brokerAccounts->keyBy('id');
            $stats = new TradeStats($this->startingBalance($user, $keyed, $filters->withoutBroker(), $tz));
            foreach ($this->trades($user, $keyed, $filters->withoutBroker(), $tz) as $trade) {
                $stats->add($trade->net_profit, $trade->r_multiple);
            }

            return ['broker' => $brokerAccounts->first()->broker->name, 'accounts' => $brokerAccounts->count()] + $stats->toArray();
        })->sortBy('broker')->values()->all();
    }

    private function day(?string $value, string $tz): ?CarbonImmutable
    {
        if (! $value || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        return CarbonImmutable::createFromFormat('!Y-m-d', $value, $tz) ?: null;
    }

    /**
     * @param  array<string, string>  $byKey
     * @return array{labels: list<string>, values: list<string>}
     */
    private function series(array $byKey): array
    {
        ksort($byKey);

        return ['labels' => array_keys($byKey), 'values' => array_values($byKey)];
    }

    /**
     * @param  array<string, TradeStats>  $groups
     * @return array{labels: list<string>, values: list<string>, trades: list<int>, win_rate: list<?string>}
     */
    private function grouped(array $groups, ?callable $label = null): array
    {
        return [
            'labels' => array_map(fn ($k) => $label ? $label((string) $k) : (string) $k, array_keys($groups)),
            'values' => array_map(fn (TradeStats $s) => $s->netProfit(), array_values($groups)),
            'trades' => array_map(fn (TradeStats $s) => $s->total, array_values($groups)),
            'win_rate' => array_map(fn (TradeStats $s) => $s->winRate(), array_values($groups)),
        ];
    }

    /**
     * @param  array<string, TradeStats>  $groups
     * @return array<string, TradeStats>
     */
    private function sortByNet(array $groups): array
    {
        uasort($groups, fn (TradeStats $a, TradeStats $b) => BigDecimal::of($b->netProfit())->compareTo($a->netProfit()));

        return $groups;
    }

    /**
     * @param  array<string, TradeStats>  $groups
     * @return array<string, TradeStats>
     */
    private function otherLast(array $groups): array
    {
        if (isset($groups['Other'])) {
            $other = $groups['Other'];
            unset($groups['Other']);
            $groups['Other'] = $other;
        }

        return $groups;
    }

    /**
     * @param  array<string, TradeStats>  $groups
     * @param  list<string>  $order
     * @return array<string, TradeStats>
     */
    private function ordered(array $groups, array $order): array
    {
        return array_filter(array_replace(array_fill_keys($order, null), $groups));
    }
}
