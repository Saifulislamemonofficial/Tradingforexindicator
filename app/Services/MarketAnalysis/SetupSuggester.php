<?php

namespace App\Services\MarketAnalysis;

/**
 * Rule-based trade ideas for the trader to judge. Two patterns:
 *
 *  1. Breakout retest: a level was broken and retested (held) within the
 *     last `recentBars` bars → trade in the breakout direction.
 *  2. Level bounce: price is at, or within `nearAtr` × ATR of, a level that
 *     has held before → buy at support / sell at resistance.
 *
 * Stop loss goes beyond the far edge of the zone plus `slBufferAtr` × ATR.
 * Targets are the next opposing levels; if none exists the target is 2R (or
 * the recent high/low when a pullback entry's 2R is already behind price),
 * and the idea says which. Every idea carries pass/fail checks; the count of passed checks
 * is shown, never a win probability.
 */
final class SetupSuggester
{
    public const RETEST = 'breakout_retest';

    public const BOUNCE = 'level_bounce';

    public function __construct(
        private readonly float $minRiskReward = 1.5,
        private readonly float $slBufferAtr = 0.25,
        private readonly int $recentBars = 10,
        private readonly float $nearAtr = 0.5,
        private readonly int $strongTouches = 3,
        private readonly int $maxSetups = 3,
    ) {}

    /**
     * @param  list<Candle>  $candles
     * @param  list<Level>  $levels
     * @param  array{direction: string}  $trend
     * @return list<array<string, mixed>>
     */
    public function suggest(array $candles, array $levels, float $atr, array $trend): array
    {
        $count = count($candles);
        if ($count === 0 || $atr <= 0) {
            return [];
        }
        $last = $candles[$count - 1];
        $close = $last->close;
        $setups = [];

        foreach ($levels as $level) {
            $event = $level->lastEvent();
            $role = $level->role($close);

            // 1. Breakout retest, still holding.
            if ($event !== null && $event->type === LevelEvent::RETEST && $event->index >= $count - $this->recentBars) {
                $dir = $event->direction;
                $holding = $dir === 1 ? $close > $level->zoneLow : $close < $level->zoneHigh;
                if ($holding) {
                    $edge = $dir === 1 ? $level->zoneHigh : $level->zoneLow;
                    $farFromZone = abs($close - $edge) > $atr;
                    $setups[] = $this->build(self::RETEST, $dir, $farFromZone ? $edge : $close, $farFromZone ? 'limit' : 'market',
                        $level, $levels, $atr, $trend, $candles, ['bars_ago' => $count - 1 - $event->index]);

                    continue;
                }
            }

            // 2. Bounce at a level that has held before.
            $dir = $role === Level::SUPPORT ? 1 : -1;
            $distance = $dir === 1 ? $close - $level->zoneHigh : $level->zoneLow - $close;
            if ($level->contains($close) || ($distance >= 0 && $distance <= $this->nearAtr * $atr)) {
                $setups[] = $this->build(self::BOUNCE, $dir, $close, 'market', $level, $levels, $atr, $trend, $candles, []);
            }
        }

        $setups = array_values(array_filter($setups));
        usort($setups, fn (array $a, array $b) => [$b['checks_passed'], $b['risk_reward'] ?? 0] <=> [$a['checks_passed'], $a['risk_reward'] ?? 0]);

        return array_slice($setups, 0, $this->maxSetups);
    }

    /**
     * @param  list<Level>  $levels
     * @param  array{direction: string}  $trend
     * @param  list<Candle>  $candles
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>|null
     */
    private function build(string $type, int $dir, float $entry, string $entryType, Level $level, array $levels, float $atr, array $trend, array $candles, array $context): ?array
    {
        $last = $candles[count($candles) - 1];
        $buffer = $this->slBufferAtr * $atr;
        $stop = $dir === 1 ? $level->zoneLow - $buffer : $level->zoneHigh + $buffer;
        $risk = ($entry - $stop) * $dir;
        if ($risk <= 0) {
            return null;
        }

        // Next opposing levels beyond the entry, nearest first. Target the near edge.
        $opposing = array_filter($levels, fn (Level $l) => $l !== $level && ($dir === 1 ? $l->zoneLow > $entry : $l->zoneHigh < $entry));
        usort($opposing, fn (Level $a, Level $b) => $dir === 1 ? $a->zoneLow <=> $b->zoneLow : $b->zoneHigh <=> $a->zoneHigh);
        $targets = [];
        foreach (array_slice($opposing, 0, 2) as $target) {
            $price = $dir === 1 ? $target->zoneLow : $target->zoneHigh;
            $targets[] = ['price' => $price, 'basis' => 'level', 'level' => $target->price, 'touches' => $target->touches()];
        }
        if ($targets === []) {
            $twoR = $entry + 2 * $risk * $dir;
            // For a pullback (limit) entry the 2R price can already be behind the
            // current price; then aim for the recent extreme instead.
            $recent = array_slice($candles, -20);
            $extreme = $dir === 1 ? max(array_map(fn (Candle $c) => $c->high, $recent)) : min(array_map(fn (Candle $c) => $c->low, $recent));
            $targets[] = ($twoR - $last->close) * $dir > 0
                ? ['price' => $twoR, 'basis' => 'two_r', 'level' => null, 'touches' => 0]
                : ['price' => max($twoR * $dir, $extreme * $dir) * $dir, 'basis' => 'recent_extreme', 'level' => null, 'touches' => 0];
        }
        $rr = abs($targets[0]['price'] - $entry) / $risk;

        $checks = [];
        $trendDir = $trend['direction'] ?? TrendDetector::UNKNOWN;
        $side = $dir === 1 ? 'buy' : 'sell';
        if ($trendDir === TrendDetector::RANGE) {
            $checks[] = $type === self::BOUNCE
                ? ['passed' => true, 'text' => 'No clear trend: in a range, bounces at levels are the usual play.']
                : ['passed' => false, 'text' => 'No clear trend for a breakout to continue.'];
        } elseif ($trendDir === TrendDetector::UNKNOWN) {
            $checks[] = ['passed' => false, 'text' => 'Trend unknown (not enough candles).'];
        } else {
            $with = ($trendDir === TrendDetector::UP) === ($dir === 1);
            $checks[] = ['passed' => $with, 'text' => $with
                ? "Trend is {$trendDir}: this {$side} is with the trend."
                : "Trend is {$trendDir}: this {$side} goes against the trend."];
        }

        $touches = $level->touches();
        $checks[] = ['passed' => $touches >= $this->strongTouches, 'text' => $touches >= $this->strongTouches
            ? "Price turned at this level {$touches} times."
            : "Price turned at this level only {$touches} times (3+ is stronger)."];

        $failed = $level->count(LevelEvent::FAILED);
        if ($type === self::RETEST) {
            $checks[] = ['passed' => true, 'text' => 'Breakout was retested and held '.$context['bars_ago'].' bar(s) ago.'];
        } else {
            $rejection = $dir === 1
                ? $last->close > $last->open && $last->low <= $level->zoneHigh + $this->nearAtr * $atr
                : $last->close < $last->open && $last->high >= $level->zoneLow - $this->nearAtr * $atr;
            $checks[] = ['passed' => $rejection, 'text' => $rejection
                ? 'The last candle rejected the level (closed '.($dir === 1 ? 'up' : 'down').').'
                : 'No rejection candle yet: wait for a candle to close '.($dir === 1 ? 'up' : 'down').' from the level.'];
        }

        $rrText = number_format($rr, 2);
        $minText = number_format($this->minRiskReward, 2);
        $checks[] = ['passed' => $rr >= $this->minRiskReward, 'text' => $rr >= $this->minRiskReward
            ? "Reward:risk 1:{$rrText} meets your minimum of 1:{$minText}."
            : "Reward:risk 1:{$rrText} is below your minimum of 1:{$minText}."];

        return [
            'type' => $type,
            'direction' => $side,
            'entry' => $entry,
            'entry_type' => $entryType,
            'stop_loss' => $stop,
            'targets' => $targets,
            'risk_reward' => round($rr, 2),
            'level' => ['price' => $level->price, 'zone_low' => $level->zoneLow, 'zone_high' => $level->zoneHigh, 'touches' => $touches],
            'failed_breakouts_here' => $failed,
            'checks' => $checks,
            'checks_passed' => count(array_filter($checks, fn ($c) => $c['passed'])),
            'checks_total' => count($checks),
        ];
    }
}
