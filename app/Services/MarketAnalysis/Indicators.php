<?php

namespace App\Services\MarketAnalysis;

/**
 * Small, well-known indicators used by the analyzer.
 */
final class Indicators
{
    /**
     * Average True Range (Wilder smoothing). Returns null when there are
     * fewer than period + 1 candles.
     *
     * @param  list<Candle>  $candles
     */
    public static function atr(array $candles, int $period = 14): ?float
    {
        $count = count($candles);
        if ($count < $period + 1) {
            return null;
        }

        $trueRanges = [];
        for ($i = 1; $i < $count; $i++) {
            $prevClose = $candles[$i - 1]->close;
            $c = $candles[$i];
            $trueRanges[] = max($c->high - $c->low, abs($c->high - $prevClose), abs($c->low - $prevClose));
        }

        $atr = array_sum(array_slice($trueRanges, 0, $period)) / $period;
        for ($i = $period, $n = count($trueRanges); $i < $n; $i++) {
            $atr = ($atr * ($period - 1) + $trueRanges[$i]) / $period;
        }

        return $atr;
    }

    /**
     * Exponential moving average series of closes (same length as input;
     * entries before the first full period are null).
     *
     * @param  list<Candle>  $candles
     * @return list<?float>
     */
    public static function ema(array $candles, int $period): array
    {
        $out = [];
        $k = 2 / ($period + 1);
        $ema = null;
        $sum = 0.0;
        foreach ($candles as $i => $candle) {
            if ($i < $period - 1) {
                $sum += $candle->close;
                $out[] = null;

                continue;
            }
            if ($ema === null) {
                $ema = ($sum + $candle->close) / $period;
            } else {
                $ema = $candle->close * $k + $ema * (1 - $k);
            }
            $out[] = $ema;
        }

        return $out;
    }
}
