<?php

namespace App\Services\MarketAnalysis;

use Carbon\CarbonImmutable;

/**
 * Geometry for the server-rendered SVG candlestick chart: the newest
 * `bars` candles, support/resistance zones, breakout/retest markers and an
 * optional trade plan (entry, stop loss, take profit).
 */
final class CandleChart
{
    public const WIDTH = 1000;

    public const HEIGHT = 380;

    private const PAD_TOP = 12;

    private const PAD_BOTTOM = 24;

    private const PAD_RIGHT = 78;

    /**
     * @param  list<Candle>  $candles  all analysed candles, oldest first
     * @param  array<string, mixed>  $analysis  MarketAnalyzer output
     * @param  array<string, float|null>  $plan  entry / stop_loss / take_profit
     * @return array<string, mixed>
     */
    public function build(array $candles, array $analysis, array $plan = [], int $bars = 90, string $timezone = 'UTC'): array
    {
        $count = count($candles);
        $offset = max(0, $count - $bars);
        $shown = array_slice($candles, $offset);
        $n = count($shown);
        if ($n === 0) {
            return ['candles' => []];
        }

        $digits = (int) ($analysis['digits'] ?? 5);
        $low = min(array_map(fn (Candle $c) => $c->low, $shown));
        $high = max(array_map(fn (Candle $c) => $c->high, $shown));
        foreach (array_filter([$plan['stop_loss'] ?? null, $plan['take_profit'] ?? null, $plan['entry'] ?? null]) as $p) {
            $low = min($low, (float) $p);
            $high = max($high, (float) $p);
        }
        $pad = max(($high - $low) * 0.06, $high * 0.00001);
        $low -= $pad;
        $high += $pad;

        $plotW = self::WIDTH - self::PAD_RIGHT;
        $plotH = self::HEIGHT - self::PAD_TOP - self::PAD_BOTTOM;
        $step = $plotW / $n;
        $y = fn (float $price) => round(self::PAD_TOP + ($high - $price) / ($high - $low) * $plotH, 2);
        $x = fn (int $i) => round(($i + 0.5) * $step, 2);

        $bodies = [];
        foreach ($shown as $i => $c) {
            $top = $y(max($c->open, $c->close));
            $bottom = $y(min($c->open, $c->close));
            $bodies[] = [
                'x' => $x($i),
                'bx' => round($x($i) - $step * 0.32, 2),
                'bw' => round(max($step * 0.64, 1), 2),
                'wick_top' => $y($c->high),
                'wick_bottom' => $y($c->low),
                'top' => $top,
                'height' => max(round($bottom - $top, 2), 0.8),
                'up' => $c->close >= $c->open,
            ];
        }

        $zones = [];
        foreach ($analysis['levels'] ?? [] as $level) {
            if ($level['zone_high'] < $low || $level['zone_low'] > $high) {
                continue;
            }
            $zones[] = [
                'y' => $y(min($level['zone_high'], $high)),
                'height' => max(round($y(max($level['zone_low'], $low)) - $y(min($level['zone_high'], $high)), 2), 1.5),
                'line' => $y($level['price']),
                'role' => $level['role'],
                'label' => number_format($level['price'], $digits, '.', ''),
                'touches' => $level['touches'],
            ];
        }

        $markers = [];
        foreach ($analysis['levels'] ?? [] as $level) {
            foreach ($level['events'] ?? [] as $event) {
                $i = $event['index'] - $offset;
                if ($i < 0 || $i >= $n) {
                    continue;
                }
                $c = $shown[$i];
                $above = $event['direction'] === 'down';
                $markers[] = [
                    'x' => $x($i),
                    'y' => $above ? $y($c->high) - 9 : $y($c->low) + 9,
                    'type' => $event['type'],
                    'direction' => $event['direction'],
                ];
            }
        }

        $planLines = [];
        foreach (['take_profit' => 'TP', 'entry' => 'Entry', 'stop_loss' => 'SL'] as $key => $label) {
            $price = $plan[$key] ?? null;
            if ($price !== null && $price !== '' && is_numeric($price)) {
                $planLines[] = ['key' => $key, 'label' => $label, 'y' => $y((float) $price), 'price' => number_format((float) $price, $digits, '.', '')];
            }
        }

        $ticks = [];
        foreach ([0, 0.25, 0.5, 0.75, 1] as $f) {
            $price = $low + ($high - $low) * $f;
            $ticks[] = ['y' => $y($price), 'label' => number_format($price, $digits, '.', '')];
        }
        $times = [];
        foreach ([0.08, 0.36, 0.64, 0.92] as $f) {
            $i = min($n - 1, (int) floor($n * $f));
            $times[] = ['x' => $x($i), 'label' => CarbonImmutable::createFromTimestampUTC($shown[$i]->time)->setTimezone($timezone)->format('M j H:i')];
        }

        return [
            'width' => self::WIDTH,
            'height' => self::HEIGHT,
            'plot_width' => $plotW,
            'candles' => $bodies,
            'zones' => $zones,
            'markers' => $markers,
            'plan' => $planLines,
            'ticks' => $ticks,
            'times' => $times,
            'last_y' => $y($shown[$n - 1]->close),
            'last_label' => number_format($shown[$n - 1]->close, $digits, '.', ''),
            'bars' => $n,
        ];
    }
}
