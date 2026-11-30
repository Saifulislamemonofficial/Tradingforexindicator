<?php

namespace App\Services\MarketAnalysis;

/**
 * Trend from four simple votes, each shown to the trader:
 *   close vs EMA 50, EMA 20 vs EMA 50, EMA 50 slope over 10 bars,
 *   and swing structure (higher highs + higher lows, or the reverse).
 * Three or more votes the same way = trend; otherwise range / mixed.
 */
final class TrendDetector
{
    public const UP = 'up';

    public const DOWN = 'down';

    public const RANGE = 'range';

    public const UNKNOWN = 'unknown';

    /**
     * @param  list<Candle>  $candles
     * @param  list<Swing>  $swings
     * @return array{direction: string, score: int, reasons: list<array{text: string, vote: int}>}
     */
    public function detect(array $candles, array $swings): array
    {
        $count = count($candles);
        if ($count < 60) {
            return ['direction' => self::UNKNOWN, 'score' => 0, 'reasons' => [['text' => 'Not enough candles to judge the trend (60 needed).', 'vote' => 0]]];
        }

        $ema20 = Indicators::ema($candles, 20);
        $ema50 = Indicators::ema($candles, 50);
        $close = $candles[$count - 1]->close;
        $e20 = $ema20[$count - 1];
        $e50 = $ema50[$count - 1];
        $e50Before = $ema50[$count - 11];

        $reasons = [];
        $reasons[] = $close > $e50
            ? ['text' => 'Price is above the 50-period EMA.', 'vote' => 1]
            : ['text' => 'Price is below the 50-period EMA.', 'vote' => -1];
        $reasons[] = $e20 > $e50
            ? ['text' => 'The 20 EMA is above the 50 EMA.', 'vote' => 1]
            : ['text' => 'The 20 EMA is below the 50 EMA.', 'vote' => -1];
        $reasons[] = $e50 > $e50Before
            ? ['text' => 'The 50 EMA is rising.', 'vote' => 1]
            : ['text' => 'The 50 EMA is falling or flat.', 'vote' => -1];

        $highs = array_values(array_filter($swings, fn (Swing $s) => $s->type === Swing::HIGH));
        $lows = array_values(array_filter($swings, fn (Swing $s) => $s->type === Swing::LOW));
        if (count($highs) >= 2 && count($lows) >= 2) {
            [$h1, $h2] = array_slice($highs, -2);
            [$l1, $l2] = array_slice($lows, -2);
            if ($h2->price > $h1->price && $l2->price > $l1->price) {
                $reasons[] = ['text' => 'Swings make higher highs and higher lows.', 'vote' => 1];
            } elseif ($h2->price < $h1->price && $l2->price < $l1->price) {
                $reasons[] = ['text' => 'Swings make lower highs and lower lows.', 'vote' => -1];
            } else {
                $reasons[] = ['text' => 'Swing highs and lows are mixed.', 'vote' => 0];
            }
        }

        $score = array_sum(array_column($reasons, 'vote'));
        $direction = $score >= 3 ? self::UP : ($score <= -3 ? self::DOWN : self::RANGE);

        return ['direction' => $direction, 'score' => $score, 'reasons' => $reasons];
    }
}
