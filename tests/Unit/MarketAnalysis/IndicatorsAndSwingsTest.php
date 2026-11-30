<?php

namespace Tests\Unit\MarketAnalysis;

use App\Services\MarketAnalysis\Candle;
use App\Services\MarketAnalysis\Indicators;
use App\Services\MarketAnalysis\Swing;
use App\Services\MarketAnalysis\SwingDetector;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class IndicatorsAndSwingsTest extends TestCase
{
    /**
     * @param  list<array{0: float, 1: float, 2: float, 3: float}>  $ohlc
     * @return list<Candle>
     */
    private function candles(array $ohlc): array
    {
        return array_map(fn ($r, $i) => new Candle(1_700_000_000 + $i * 3600, ...$r), $ohlc, array_keys($ohlc));
    }

    public function test_atr_uses_true_range_and_wilder_smoothing(): void
    {
        // True ranges: bar1 max(2, |11-10|, |9-10|) = 2; bar2 gap up: max(1, |14-11|, |13-11|) = 3; bar3: 4.
        $candles = $this->candles([[10, 10, 10, 10], [10, 11, 9, 11], [13, 14, 13, 13.5], [13.5, 15, 11, 12]]);

        $this->assertEqualsWithDelta((2 + 3) / 2, Indicators::atr(array_slice($candles, 0, 3), 2), 1e-12);
        $this->assertEqualsWithDelta((2.5 * 1 + 4) / 2, Indicators::atr($candles, 2), 1e-12);
        $this->assertNull(Indicators::atr(array_slice($candles, 0, 2), 2));
    }

    public function test_ema_seeds_with_sma_then_smooths(): void
    {
        $candles = $this->candles([[1, 1, 1, 1], [2, 2, 2, 2], [3, 3, 3, 3], [6, 6, 6, 6]]);
        $ema = Indicators::ema($candles, 3);

        $this->assertSame([null, null], array_slice($ema, 0, 2));
        $this->assertEqualsWithDelta(2.0, $ema[2], 1e-12);
        $this->assertEqualsWithDelta(6 * 0.5 + 2 * 0.5, $ema[3], 1e-12);
    }

    public function test_swings_need_lower_bars_on_both_sides_and_report_flat_tops_once(): void
    {
        $highs = [1, 2, 5, 3, 2, 3, 4, 4, 3, 2, 1, 2];
        $candles = $this->candles(array_map(fn ($h) => [$h - 0.5, $h, $h - 1, $h - 0.5], $highs));

        $swings = (new SwingDetector)->find($candles, 2);
        $highsFound = array_values(array_filter($swings, fn (Swing $s) => $s->type === Swing::HIGH));
        $lowsFound = array_values(array_filter($swings, fn (Swing $s) => $s->type === Swing::LOW));

        $this->assertSame([2, 6], array_map(fn (Swing $s) => $s->index, $highsFound)); // flat top 6–7 reported at 6
        $this->assertSame([5.0, 4.0], array_map(fn (Swing $s) => $s->price, $highsFound));
        $this->assertSame([4], array_map(fn (Swing $s) => $s->index, $lowsFound)); // last 2 bars cannot be confirmed
    }

    public function test_candle_rejects_impossible_bars(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Candle(1_700_000_000, 1.2, 1.1, 1.0, 1.15);
    }
}
