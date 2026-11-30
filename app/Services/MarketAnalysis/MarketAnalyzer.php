<?php

namespace App\Services\MarketAnalysis;

/**
 * Pure analysis of a candle series (no database): ATR, swings, trend,
 * support/resistance zones with breakout/retest history, and rule-based
 * setup ideas. Output is plain arrays, rounded to the symbol's digits.
 */
final class MarketAnalyzer
{
    public const MIN_CANDLES = 50;

    /** Sensitivity → swing strength (bars each side) and zone width (× ATR). */
    public const SENSITIVITY = [
        'low' => ['strength' => 5, 'zone' => 0.6],
        'normal' => ['strength' => 3, 'zone' => 0.5],
        'high' => ['strength' => 2, 'zone' => 0.4],
    ];

    public function __construct(
        private readonly SwingDetector $swings = new SwingDetector,
        private readonly LevelDetector $levels = new LevelDetector,
        private readonly BreakoutDetector $breakouts = new BreakoutDetector,
        private readonly TrendDetector $trend = new TrendDetector,
    ) {}

    /**
     * @param  list<Candle>  $candles  oldest first
     * @param  array{digits?: int, sensitivity?: string, min_rr?: float, max_levels?: int, retest_window?: int}  $options
     * @return array<string, mixed>
     */
    public function analyze(array $candles, array $options = []): array
    {
        $candles = array_values($candles);
        $digits = $options['digits'] ?? 5;
        $count = count($candles);

        if ($count < self::MIN_CANDLES) {
            return [
                'ready' => false,
                'candles' => $count,
                'message' => 'At least '.self::MIN_CANDLES." candles are needed for analysis ({$count} available).",
            ];
        }

        $sens = self::SENSITIVITY[$options['sensitivity'] ?? 'normal'] ?? self::SENSITIVITY['normal'];
        $atr = Indicators::atr($candles, 14);
        $swings = $this->swings->find($candles, $sens['strength']);
        $trend = $this->trend->detect($candles, $swings);
        $last = $candles[$count - 1];

        $levels = $this->levels->detect($swings, $atr * $sens['zone']);
        foreach ($levels as $level) {
            $this->breakouts->scan($candles, $level, $options['retest_window'] ?? 20);
            $level->score = $this->score($level, $count);
        }

        usort($levels, fn (Level $a, Level $b) => $b->score <=> $a->score);
        $levels = array_slice($levels, 0, $options['max_levels'] ?? 8);
        usort($levels, fn (Level $a, Level $b) => $b->price <=> $a->price);

        $setups = (new SetupSuggester(minRiskReward: (float) ($options['min_rr'] ?? 1.5)))
            ->suggest($candles, $levels, $atr, $trend);

        $round = fn (float $p) => round($p, $digits);

        return [
            'ready' => true,
            'candles' => $count,
            'first_time' => $candles[0]->time,
            'last_time' => $last->time,
            'last_close' => $round($last->close),
            'atr' => round($atr, $digits + 1),
            'digits' => $digits,
            'trend' => $trend,
            'levels' => array_map(fn (Level $l) => $this->levelToArray($l, $candles, $last->close, $round), $levels),
            'events' => $this->recentEvents($levels, $round),
            'setups' => array_map(fn (array $s) => $this->roundSetup($s, $round), $setups),
            'swings' => array_map(fn (Swing $s) => ['index' => $s->index, 'time' => $s->time, 'price' => $round($s->price), 'type' => $s->type], $swings),
        ];
    }

    /**
     * Strength score used only to pick which zones to show:
     * touches + 1.5 per held retest + 1 if touched in the latest quarter of the data.
     */
    private function score(Level $level, int $count): float
    {
        $recent = $level->lastTouchIndex() >= $count * 0.75 ? 1 : 0;

        return $level->touches() + 1.5 * $level->count(LevelEvent::RETEST) + $recent;
    }

    /**
     * @param  list<Candle>  $candles
     * @return array<string, mixed>
     */
    private function levelToArray(Level $level, array $candles, float $close, \Closure $round): array
    {
        return [
            'price' => $round($level->price),
            'zone_low' => $round($level->zoneLow),
            'zone_high' => $round($level->zoneHigh),
            'role' => $level->role($close),
            'inside' => $level->contains($close),
            'touches' => $level->touches(),
            'breakouts' => $level->count(LevelEvent::BREAKOUT),
            'retests' => $level->count(LevelEvent::RETEST),
            'failed_breakouts' => $level->count(LevelEvent::FAILED),
            'first_touch' => $candles[$level->firstTouchIndex()]->time,
            'last_touch' => $level->lastTouchTime(),
            'distance' => $round(abs($close - $level->price)),
            'score' => $level->score,
            'events' => array_map(fn (LevelEvent $e) => $this->eventToArray($e, $level, $round), $level->events),
        ];
    }

    /**
     * @param  list<Level>  $levels
     * @return list<array<string, mixed>>
     */
    private function recentEvents(array $levels, \Closure $round): array
    {
        $events = [];
        foreach ($levels as $level) {
            foreach ($level->events as $event) {
                $events[] = $this->eventToArray($event, $level, $round);
            }
        }
        usort($events, fn ($a, $b) => $b['index'] <=> $a['index']);

        return array_slice($events, 0, 15);
    }

    /**
     * @return array<string, mixed>
     */
    private function eventToArray(LevelEvent $e, Level $level, \Closure $round): array
    {
        return [
            'type' => $e->type,
            'direction' => $e->direction === 1 ? 'up' : 'down',
            'index' => $e->index,
            'time' => $e->time,
            'close' => $round($e->close),
            'level' => $round($level->price),
        ];
    }

    /**
     * @param  array<string, mixed>  $setup
     * @return array<string, mixed>
     */
    private function roundSetup(array $setup, \Closure $round): array
    {
        $setup['entry'] = $round($setup['entry']);
        $setup['stop_loss'] = $round($setup['stop_loss']);
        $setup['targets'] = array_map(fn ($t) => ['price' => $round($t['price']), 'level' => $t['level'] === null ? null : $round($t['level'])] + $t, $setup['targets']);
        foreach (['price', 'zone_low', 'zone_high'] as $k) {
            $setup['level'][$k] = $round($setup['level'][$k]);
        }

        return $setup;
    }
}
