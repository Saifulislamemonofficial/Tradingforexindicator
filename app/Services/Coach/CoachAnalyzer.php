<?php

namespace App\Services\Coach;

use App\Enums\CoachPeriod;
use App\Enums\TradingMistake;
use App\Models\RiskSetting;
use App\Models\Trade;
use App\Models\TradingStrategy;
use App\Models\User;
use App\Services\Analytics\MarketSession;
use App\Services\Analytics\PerformanceAnalytics;
use App\Services\Analytics\PerformanceFilters;
use App\Services\Analytics\TradeStats;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Computes every number the coach talks about, from the user's own closed
 * trades in one period and account currency. Nothing here is estimated or
 * generated: the AI provider later only writes text around these facts.
 *
 * Trades belong to a period by close time in the user's timezone (the same
 * selection as the dashboard). Definitions:
 *  - overtrading day: more trades opened that day than the user's
 *    max-trades-per-day risk rule, or (without a rule) more than
 *    max(floor, 2 × median trades per active day)
 *  - revenge candidate: a trade opened within N minutes after a losing trade
 *    closed; "escalated" when its volume is larger than the losing trade's
 *  - streaks: consecutive wins / losses in close order (breakeven ends both)
 */
class CoachAnalyzer
{
    private const EXTRA_COLUMNS = ['volume', 'stop_loss', 'risk_amount', 'emotion', 'emotion_after', 'confidence', 'followed_plan', 'mistake_tags'];

    public function __construct(private readonly PerformanceAnalytics $performance) {}

    /**
     * @return array<string, mixed>
     */
    public function facts(User $user, CoachPeriod $period, CarbonImmutable $start, string $currency): array
    {
        $tz = $user->timezone ?: 'UTC';
        $start = $period->start(CarbonImmutable::parse($start->format('Y-m-d'), $tz));
        $end = $period->end($start);
        $prevStart = $period->previousStart($start);

        $trades = $this->trades($user, $start, $end, $currency);
        $previous = $this->trades($user, $prevStart, $period->end($prevStart), $currency);

        $summary = $this->stats($trades);
        $minSample = (int) config('tradepilot.coach.min_sample', 10);

        return [
            'period' => [
                'type' => $period->value,
                'title' => $period->title($start),
                'start' => $start->format('Y-m-d'),
                'end' => $end->format('Y-m-d'),
                'timezone' => $tz,
                'complete' => $end->endOfDay()->lessThan(CarbonImmutable::now($tz)),
            ],
            'currency' => $currency,
            'sample' => [
                'trades' => $trades->count(),
                'min_sample' => $minSample,
                'small_sample' => $trades->count() < $minSample,
            ],
            'summary' => $this->summary($summary),
            'previous' => $this->previous($previous, $prevStart, $period->end($prevStart), $summary),
            'streaks' => $this->streaks($trades),
            'sessions' => $this->sessions($trades),
            'strategies' => $this->strategies($user, $trades),
            'symbols' => $this->grouped($trades, fn (Trade $t) => $t->symbol),
            'directions' => $this->grouped($trades, fn (Trade $t) => ucfirst($t->direction->value)),
            'weekdays' => $this->weekdays($trades, $tz),
            'psychology' => $this->psychology($trades),
            'risk' => $this->risk($trades),
            'overtrading' => $this->overtrading($user, $trades, $tz),
            'revenge' => $this->revenge($trades, $tz),
        ];
    }

    /**
     * @return Collection<int, Trade>
     */
    private function trades(User $user, CarbonImmutable $from, CarbonImmutable $to, string $currency): Collection
    {
        return $this->performance->selection($user, new PerformanceFilters(
            from: $from->format('Y-m-d'), to: $to->format('Y-m-d'), currency: $currency,
        ), self::EXTRA_COLUMNS)['trades'];
    }

    private function stats(Collection $trades): TradeStats
    {
        $stats = new TradeStats;
        foreach ($trades as $trade) {
            $stats->add($trade->net_profit, $trade->r_multiple);
        }

        return $stats;
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(TradeStats $stats): array
    {
        $row = $stats->toArray();
        unset($row['max_drawdown_percent']); // no balance base inside one period

        return $row;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function previous(Collection $trades, CarbonImmutable $start, CarbonImmutable $end, TradeStats $current): ?array
    {
        if ($trades->isEmpty()) {
            return null;
        }
        $prev = $this->stats($trades);

        return [
            'start' => $start->format('Y-m-d'),
            'end' => $end->format('Y-m-d'),
            'total' => $prev->total,
            'net_profit' => $prev->netProfit(),
            'win_rate' => $prev->winRate(),
            'profit_factor' => $prev->profitFactor(),
            'net_profit_change' => self::money(BigDecimal::of($current->netProfit())->minus($prev->netProfit())),
            'win_rate_change' => $current->winRate() !== null && $prev->winRate() !== null
                ? (string) BigDecimal::of($current->winRate())->minus($prev->winRate())->toScale(2) : null,
            'trades_change' => $current->total - $prev->total,
        ];
    }

    /**
     * @return array{longest_winning: int, longest_losing: int, current: ?string}
     */
    private function streaks(Collection $trades): array
    {
        $win = $loss = $bestWin = $bestLoss = 0;
        foreach ($trades as $trade) {
            $net = BigDecimal::of($trade->net_profit);
            $win = $net->isPositive() ? $win + 1 : 0;
            $loss = $net->isNegative() ? $loss + 1 : 0;
            $bestWin = max($bestWin, $win);
            $bestLoss = max($bestLoss, $loss);
        }

        return [
            'longest_winning' => $bestWin,
            'longest_losing' => $bestLoss,
            'current' => $win > 0 ? "{$win} wins" : ($loss > 0 ? "{$loss} losses" : null),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function sessions(Collection $trades): array
    {
        $rows = $this->grouped($trades, fn (Trade $t) => MarketSession::forTime($t->opened_at)->label(), sort: false);
        $order = array_map(fn (MarketSession $s) => $s->label(), MarketSession::cases());
        usort($rows, fn ($a, $b) => array_search($a['label'], $order, true) <=> array_search($b['label'], $order, true));

        return $rows;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function strategies(User $user, Collection $trades): array
    {
        $names = TradingStrategy::query()->ownedBy($user)->withTrashed()
            ->whereIn('id', $trades->pluck('trading_strategy_id')->filter()->unique())->pluck('name', 'id');

        return $this->grouped($trades, fn (Trade $t) => $t->trading_strategy_id
            ? ($names[$t->trading_strategy_id] ?? 'Deleted strategy')
            : 'No strategy');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function weekdays(Collection $trades, string $tz): array
    {
        $rows = $this->grouped($trades, fn (Trade $t) => $t->opened_at->setTimezone($tz)->format('l'), sort: false);
        $order = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
        usort($rows, fn ($a, $b) => array_search($a['label'], $order, true) <=> array_search($b['label'], $order, true));

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    private function psychology(Collection $trades): array
    {
        $journaled = $trades->filter(fn (Trade $t) => $t->hasPsychology())->count();
        $followed = $this->stats($trades->filter(fn (Trade $t) => $t->followed_plan === true));
        $broken = $this->stats($trades->filter(fn (Trade $t) => $t->followed_plan === false));

        $mistakes = [];
        foreach ($trades as $trade) {
            foreach ($trade->mistakeList() as $mistake) {
                $mistakes[$mistake->value] ??= new TradeStats;
                $mistakes[$mistake->value]->add($trade->net_profit, $trade->r_multiple);
            }
        }
        $mistakeRows = [];
        foreach ($mistakes as $key => $stats) {
            $mistakeRows[] = ['key' => $key, 'label' => TradingMistake::from($key)->label()] + $this->row($stats);
        }
        // Most frequent first, then most costly.
        usort($mistakeRows, fn ($a, $b) => $b['total'] <=> $a['total'] ?: BigDecimal::of($a['net_profit'])->compareTo($b['net_profit']));

        $withMistakes = $this->stats($trades->filter(fn (Trade $t) => $t->mistakeList() !== []));
        $planAnswered = $followed->total + $broken->total;

        return [
            'journaled' => $journaled,
            'coverage' => $trades->isEmpty() ? null : self::percent($journaled, $trades->count()),
            'plan_answered' => $planAnswered,
            'plan_adherence' => $planAnswered === 0 ? null : self::percent($followed->total, $planAnswered),
            'plan_followed' => $followed->total ? $this->row($followed) : null,
            'plan_broken' => $broken->total ? $this->row($broken) : null,
            'trades_with_mistakes' => $withMistakes->total,
            'net_with_mistakes' => $withMistakes->total ? $withMistakes->netProfit() : null,
            'mistakes' => $mistakeRows,
            'emotions' => $this->grouped($trades->filter(fn (Trade $t) => $t->emotion !== null), fn (Trade $t) => ucfirst($t->emotion)),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function risk(Collection $trades): array
    {
        $noStop = $this->stats($trades->filter(fn (Trade $t) => $t->stop_loss === null));

        return [
            'without_stop_loss' => $noStop->total,
            'net_without_stop_loss' => $noStop->total ? $noStop->netProfit() : null,
            'with_defined_risk' => $trades->filter(fn (Trade $t) => $t->risk_amount !== null)->count(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function overtrading(User $user, Collection $trades, string $tz): array
    {
        $byDay = $trades->groupBy(fn (Trade $t) => $t->opened_at->setTimezone($tz)->format('Y-m-d'))->sortKeys();
        $counts = $byDay->map->count()->values()->sort()->values();
        $median = $counts->isEmpty() ? null : (string) BigDecimal::of((string) $counts->median())->toScale(1, RoundingMode::HALF_UP);

        $rule = RiskSetting::query()->ownedBy($user)->whereNull('trading_account_id')->value('max_trades_per_day');
        if ($rule) {
            $threshold = (int) $rule;
            $source = 'risk_rule';
        } else {
            $floor = (int) config('tradepilot.coach.overtrading_floor', 5);
            $threshold = max($floor, (int) ceil(2 * (float) ($median ?? 0)));
            $source = 'typical_day';
        }

        $days = [];
        $over = collect();
        foreach ($byDay as $day => $dayTrades) {
            if ($dayTrades->count() > $threshold) {
                $days[] = ['date' => $day, 'trades' => $dayTrades->count(), 'net_profit' => $this->stats($dayTrades)->netProfit()];
                $over = $over->merge($dayTrades);
            }
        }
        $overIds = $over->pluck('id')->flip();
        $overStats = $this->stats($over->sortBy(fn (Trade $t) => $t->closed_at->getTimestamp())->values());
        $otherStats = $this->stats($trades->reject(fn (Trade $t) => isset($overIds[$t->id])));

        return [
            'threshold' => $threshold,
            'threshold_source' => $source,
            'active_days' => $byDay->count(),
            'median_trades_per_day' => $median,
            'max_trades_in_a_day' => $counts->max() ?? 0,
            'days' => $days,
            'trades_on_those_days' => $overStats->total,
            'net_on_those_days' => $overStats->total ? $overStats->netProfit() : null,
            'win_rate_on_those_days' => $overStats->winRate(),
            'win_rate_other_days' => $otherStats->winRate(),
            'net_other_days' => $otherStats->total ? $otherStats->netProfit() : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function revenge(Collection $trades, string $tz): array
    {
        $window = (int) config('tradepilot.coach.revenge_window_minutes', 30);
        $losses = $trades->filter(fn (Trade $t) => BigDecimal::of($t->net_profit)->isNegative())
            ->sortBy(fn (Trade $t) => $t->closed_at->getTimestamp())->values();

        $candidates = [];
        foreach ($trades->sortBy(fn (Trade $t) => $t->opened_at->getTimestamp()) as $trade) {
            $opened = $trade->opened_at->getTimestamp();
            $trigger = null;
            foreach ($losses as $loss) {
                $closed = $loss->closed_at->getTimestamp();
                if ($closed > $opened) {
                    break;
                }
                if ($loss->id !== $trade->id && $opened - $closed <= $window * 60) {
                    $trigger = $loss; // keep the latest loss inside the window
                }
            }
            if ($trigger) {
                $candidates[] = [$trade, $trigger];
            }
        }

        $stats = new TradeStats;
        $escalated = 0;
        $examples = [];
        usort($candidates, fn ($a, $b) => $a[0]->closed_at->getTimestamp() <=> $b[0]->closed_at->getTimestamp());
        foreach ($candidates as [$trade, $loss]) {
            $stats->add($trade->net_profit, $trade->r_multiple);
            $bigger = $trade->volume !== null && $loss->volume !== null && BigDecimal::of($trade->volume)->isGreaterThan($loss->volume);
            $escalated += $bigger ? 1 : 0;
            if (count($examples) < 5) {
                $examples[] = [
                    'opened_at' => $trade->opened_at->setTimezone($tz)->format('Y-m-d H:i'),
                    'symbol' => $trade->symbol,
                    'minutes_after_loss' => intdiv($trade->opened_at->getTimestamp() - $loss->closed_at->getTimestamp(), 60),
                    'loss_before' => $loss->net_profit,
                    'volume' => $trade->volume,
                    'volume_before' => $loss->volume,
                    'net_profit' => $trade->net_profit,
                ];
            }
        }

        $tagged = $trades->filter(fn (Trade $t) => $t->emotion === 'revenge'
            || in_array(TradingMistake::RevengeTrade, $t->mistakeList(), true))->count();

        return [
            'window_minutes' => $window,
            'trades' => $stats->total,
            'net_profit' => $stats->total ? $stats->netProfit() : null,
            'win_rate' => $stats->winRate(),
            'with_larger_volume' => $escalated,
            'tagged_by_user' => $tagged,
            'examples' => $examples,
        ];
    }

    /**
     * @param  callable(Trade): string  $key
     * @return list<array<string, mixed>>
     */
    private function grouped(Collection $trades, callable $key, bool $sort = true): array
    {
        $groups = [];
        foreach ($trades as $trade) {
            $k = $key($trade);
            $groups[$k] ??= new TradeStats;
            $groups[$k]->add($trade->net_profit, $trade->r_multiple);
        }
        $rows = [];
        foreach ($groups as $label => $stats) {
            $rows[] = ['label' => (string) $label] + $this->row($stats);
        }
        if ($sort) {
            usort($rows, fn ($a, $b) => BigDecimal::of($b['net_profit'])->compareTo($a['net_profit']) ?: $b['total'] <=> $a['total']);
        }

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    private function row(TradeStats $stats): array
    {
        return [
            'total' => $stats->total,
            'wins' => $stats->wins,
            'losses' => $stats->losses,
            'win_rate' => $stats->winRate(),
            'net_profit' => $stats->netProfit(),
            'profit_factor' => $stats->profitFactor(),
            'average_r' => $stats->averageR(),
        ];
    }

    private static function money(BigDecimal $value): string
    {
        return (string) $value->toScale(2, RoundingMode::HALF_UP);
    }

    private static function percent(int $part, int $whole): string
    {
        return (string) BigDecimal::of($part * 100)->dividedBy($whole, 2, RoundingMode::HALF_UP);
    }
}
