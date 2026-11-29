<?php

namespace App\Services\Analytics;

use App\Enums\TradingMistake;
use App\Models\Trade;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;

/**
 * Links the psychology journal to results: how trades went by emotion,
 * confidence, plan adherence, mistakes and execution rating.
 *
 * Uses the same trade selection as the dashboard (closed trades, one account
 * currency at a time). A trade only counts in a group when that field was
 * recorded; unrecorded trades are reported separately, never guessed.
 * A trade with several mistake tags counts once in each of those tags.
 */
class PsychologyAnalytics
{
    public const CONFIDENCE_BANDS = [
        'low' => ['label' => 'Low (1–3)', 'min' => 1, 'max' => 3],
        'medium' => ['label' => 'Medium (4–6)', 'min' => 4, 'max' => 6],
        'high' => ['label' => 'High (7–10)', 'min' => 7, 'max' => 10],
    ];

    private const COLUMNS = ['emotion', 'emotion_after', 'confidence', 'followed_plan', 'mistake_tags', 'rating'];

    public function __construct(private readonly PerformanceAnalytics $performance) {}

    /**
     * @return array<string, mixed>
     */
    public function report(User $user, PerformanceFilters $filters): array
    {
        $selection = $this->performance->selection($user, $filters, self::COLUMNS);
        /** @var Collection<int, Trade> $trades */
        $trades = $selection['trades'];

        $all = new TradeStats;
        $groups = ['emotion' => [], 'emotion_after' => [], 'confidence' => [], 'plan' => [], 'mistake' => [], 'rating' => [], 'mistake_free' => []];
        $journaled = 0;
        $confidence = ['win' => [0, 0], 'loss' => [0, 0]]; // [sum, count]

        foreach ($trades as $trade) {
            $all->add($trade->net_profit, $trade->r_multiple);
            $add = function (string $group, string $key) use (&$groups, $trade) {
                $groups[$group][$key] ??= new TradeStats;
                $groups[$group][$key]->add($trade->net_profit, $trade->r_multiple);
            };

            if ($trade->hasPsychology()) {
                $journaled++;
                $add('mistake_free', $trade->mistakeList() ? 'with' : 'without');
            }
            if ($trade->emotion) {
                $add('emotion', $trade->emotion);
            }
            if ($trade->emotion_after) {
                $add('emotion_after', $trade->emotion_after);
            }
            if ($trade->confidence !== null) {
                $add('confidence', self::confidenceBand($trade->confidence));
                $net = BigDecimal::of($trade->net_profit);
                if (! $net->isZero()) {
                    $side = $net->isPositive() ? 'win' : 'loss';
                    $confidence[$side][0] += $trade->confidence;
                    $confidence[$side][1]++;
                }
            }
            if ($trade->followed_plan !== null) {
                $add('plan', $trade->followed_plan ? 'followed' : 'broken');
            }
            foreach ($trade->mistakeList() as $mistake) {
                $add('mistake', $mistake->value);
            }
            if ($trade->rating) {
                $add('rating', (string) $trade->rating);
            }
        }

        $plan = $groups['plan'];
        $answered = ($plan['followed']->total ?? 0) + ($plan['broken']->total ?? 0);
        $mistakes = $this->rows($groups['mistake'], fn ($k) => TradingMistake::from($k)->label());
        // Most costly first (lowest net), then most frequent.
        usort($mistakes, fn ($a, $b) => BigDecimal::of($a['net_profit'])->compareTo($b['net_profit']) ?: $b['total'] <=> $a['total']);

        return [
            'currency' => $selection['currency'],
            'currencies' => $selection['currencies'],
            'metrics' => [
                'total' => $all->total,
                'net_profit' => $all->netProfit(),
                'journaled' => $journaled,
                'coverage' => $all->total === 0 ? null : self::ratio($journaled * 100, $all->total, 1),
                'plan_answered' => $answered,
                'plan_adherence' => $answered === 0 ? null : self::ratio(($plan['followed']->total ?? 0) * 100, $answered, 1),
                'avg_confidence_win' => $confidence['win'][1] ? self::ratio($confidence['win'][0], $confidence['win'][1], 1) : null,
                'avg_confidence_loss' => $confidence['loss'][1] ? self::ratio($confidence['loss'][0], $confidence['loss'][1], 1) : null,
                'mistake_trades' => $groups['mistake_free']['with']->total ?? 0,
                'mistake_net' => isset($groups['mistake_free']['with']) ? $groups['mistake_free']['with']->netProfit() : null,
                'top_mistake' => collect($mistakes)->sortByDesc('total')->first(),
            ],
            'groups' => [
                'emotion' => $this->rows($this->ordered($groups['emotion'], Trade::EMOTIONS), fn ($k) => ucfirst($k)),
                'emotion_after' => $this->rows($this->ordered($groups['emotion_after'], Trade::EMOTIONS), fn ($k) => ucfirst($k)),
                'confidence' => $this->rows($this->ordered($groups['confidence'], array_keys(self::CONFIDENCE_BANDS)), fn ($k) => self::CONFIDENCE_BANDS[$k]['label']),
                'plan' => $this->rows($this->ordered($plan, ['followed', 'broken']), fn ($k) => $k === 'followed' ? 'Followed plan' : 'Broke plan'),
                'mistake' => $mistakes,
                'mistake_free' => $this->rows($this->ordered($groups['mistake_free'], ['without', 'with']), fn ($k) => $k === 'with' ? 'With mistakes' : 'No mistakes'),
                'rating' => $this->rows($this->ordered($groups['rating'], ['1', '2', '3', '4', '5']), fn ($k) => str_repeat('★', (int) $k)),
            ],
            'trade_ids' => $trades->pluck('id')->all(),
        ];
    }

    public static function confidenceBand(int $confidence): string
    {
        foreach (self::CONFIDENCE_BANDS as $key => $band) {
            if ($confidence >= $band['min'] && $confidence <= $band['max']) {
                return $key;
            }
        }

        return 'low';
    }

    /**
     * @param  array<string, TradeStats>  $groups
     * @return list<array<string, mixed>>
     */
    private function rows(array $groups, callable $label): array
    {
        $rows = [];
        foreach ($groups as $key => $stats) {
            $rows[] = ['key' => (string) $key, 'label' => $label((string) $key)] + $stats->toArray();
        }

        return $rows;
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

    private static function ratio(int $a, int $b, int $scale): string
    {
        return (string) BigDecimal::of($a)->dividedBy($b, $scale, RoundingMode::HALF_UP);
    }
}
