<?php

namespace App\Services\MarketAnalysis;

/**
 * Finds swing highs and lows (fractal pivots).
 *
 * Bar i is a swing high when its high is above the highs of the `strength`
 * bars before it and not below the highs of the `strength` bars after it
 * (strict on the left, so a flat top is reported once, at its first bar).
 * Swing lows mirror this. The last `strength` bars can never be confirmed.
 */
final class SwingDetector
{
    /**
     * @param  list<Candle>  $candles
     * @return list<Swing>
     */
    public function find(array $candles, int $strength = 3): array
    {
        $swings = [];
        $count = count($candles);

        for ($i = $strength; $i < $count - $strength; $i++) {
            $c = $candles[$i];
            $isHigh = true;
            $isLow = true;

            for ($j = 1; $j <= $strength; $j++) {
                $left = $candles[$i - $j];
                $right = $candles[$i + $j];
                if ($left->high >= $c->high || $right->high > $c->high) {
                    $isHigh = false;
                }
                if ($left->low <= $c->low || $right->low < $c->low) {
                    $isLow = false;
                }
            }

            if ($isHigh) {
                $swings[] = new Swing($i, $c->time, $c->high, Swing::HIGH);
            }
            if ($isLow) {
                $swings[] = new Swing($i, $c->time, $c->low, Swing::LOW);
            }
        }

        return $swings;
    }
}
