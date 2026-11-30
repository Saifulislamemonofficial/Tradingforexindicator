<?php

/**
 * Regenerates the hand-designed candle fixtures used by the market analysis
 * tests. Each scenario is a list of waypoints [bar => close]; closes are
 * interpolated linearly between waypoints, every candle opens at the
 * previous close and has a fixed wick, and some bars override the low/high
 * to make a retest wick. Run: php tests/Fixtures/candles/generate.php
 */
function build(string $file, int $start, int $step, array $waypoints, float $wick, int $digits, array $lowOverride = [], array $highOverride = []): void
{
    ksort($waypoints);
    $bars = array_keys($waypoints);
    $last = max($bars);
    $closes = [];
    for ($i = 0; $i <= $last; $i++) {
        foreach ($bars as $k => $bar) {
            $next = $bars[$k + 1] ?? null;
            if ($i === $bar) {
                $closes[$i] = $waypoints[$bar];
                break;
            }
            if ($next !== null && $i > $bar && $i < $next) {
                $closes[$i] = $waypoints[$bar] + ($waypoints[$next] - $waypoints[$bar]) * ($i - $bar) / ($next - $bar);
                break;
            }
        }
    }

    $fh = fopen(__DIR__.'/'.$file, 'w');
    fwrite($fh, "time,open,high,low,close,volume\n");
    for ($i = 0; $i <= $last; $i++) {
        $close = round($closes[$i], $digits);
        $open = round($i === 0 ? $closes[0] : $closes[$i - 1], $digits);
        $high = round($highOverride[$i] ?? max($open, $close) + $wick, $digits);
        $low = round($lowOverride[$i] ?? min($open, $close) - $wick, $digits);
        $f = fn ($v) => number_format($v, $digits, '.', '');
        fwrite($fh, implode(',', [$start + $i * $step, $f($open), $f($high), $f($low), $f($close), 100 + $i])."\n");
    }
    fclose($fh);
}

$start = 1793577600; // 2026-11-02 00:00:00 UTC

// EURUSD H1: range 1.0900-1.1000 (resistance tested 3 times), breakout up,
// pullback whose wick retests the old resistance and closes above it, trend up.
build('eurusd_h1_breakout_retest.csv', $start, 3600, [
    0 => 1.0950, 5 => 1.0900, 15 => 1.1000, 25 => 1.0900, 35 => 1.1000, 45 => 1.0905,
    55 => 1.0998, 65 => 1.0920, 75 => 1.1040, 80 => 1.1060, 84 => 1.1020, 95 => 1.1100,
    105 => 1.1075, 119 => 1.1120,
], 0.0002, 5, lowOverride: [84 => 1.1001]);

// XAUUSD H1: support at 2000 held three times, a breakdown that failed
// (closed back above within two bars), rally, then back at support where
// the last candles close up.
build('xauusd_h1_failed_breakdown_bounce.csv', $start, 3600, [
    0 => 2015.0, 10 => 2000.0, 20 => 2030.0, 30 => 2000.5, 40 => 2029.0, 50 => 1999.8,
    56 => 2012.0, 60 => 1990.0, 62 => 2008.0, 72 => 2028.5, 84 => 2000.9, 85 => 2001.6,
], 0.3, 2);
