<?php

namespace Tests\Unit\MarketAnalysis;

use App\Services\MarketAnalysis\BreakoutDetector;
use App\Services\MarketAnalysis\Candle;
use App\Services\MarketAnalysis\Level;
use App\Services\MarketAnalysis\LevelDetector;
use App\Services\MarketAnalysis\LevelEvent;
use App\Services\MarketAnalysis\Swing;
use PHPUnit\Framework\TestCase;

class LevelsAndBreakoutsTest extends TestCase
{
    private function swing(int $i, float $price, string $type = Swing::HIGH): Swing
    {
        return new Swing($i, 1_700_000_000 + $i * 3600, $price, $type);
    }

    /**
     * Candles from closes: open = previous close, wick 0.2 beyond the body
     * unless a low/high is given.
     *
     * @param  list<float|array{0: float, 1?: float|null, 2?: float|null}>  $closes  close or [close, low, high]
     * @return list<Candle>
     */
    private function series(array $closes): array
    {
        $out = [];
        $prev = is_array($closes[0]) ? $closes[0][0] : $closes[0];
        foreach ($closes as $i => $item) {
            [$close, $low, $high] = array_pad((array) $item, 3, null);
            $out[] = new Candle(1_700_000_000 + $i * 3600, $prev, $high ?? max($prev, $close) + 0.2, $low ?? min($prev, $close) - 0.2, $close);
            $prev = $close;
        }

        return $out;
    }

    private function level(float $low, float $high): Level
    {
        return new Level(($low + $high) / 2, $low, $high, [$this->swing(0, $high), $this->swing(1, $low)]);
    }

    public function test_swings_within_tolerance_form_a_zone_and_singles_are_dropped(): void
    {
        $levels = (new LevelDetector)->detect([
            $this->swing(3, 100.0), $this->swing(9, 100.4), $this->swing(15, 99.8),
            $this->swing(20, 95.0, Swing::LOW), $this->swing(30, 95.3, Swing::LOW),
            $this->swing(40, 110.0),
        ], tolerance: 0.5);

        $this->assertCount(2, $levels);
        [$support, $resistance] = $levels; // sorted by price
        $this->assertSame(2, $support->touches());
        $this->assertEqualsWithDelta(95.15, $support->price, 1e-9);
        $this->assertEqualsWithDelta(94.9, $support->zoneLow, 1e-9);   // widened to ± tolerance / 2
        $this->assertEqualsWithDelta(95.4, $support->zoneHigh, 1e-9);
        $this->assertSame(3, $resistance->touches());
        $this->assertEqualsWithDelta(99.8, $resistance->zoneLow, 1e-9);
        $this->assertEqualsWithDelta(100.4, $resistance->zoneHigh, 1e-9);
    }

    public function test_overlapping_zones_are_merged(): void
    {
        // The first group drifts up to 100.8; the second (101.0, 101.05) is split off
        // but its widened zone starts at 100.775, inside the first zone.
        $prices = [100.0, 100.4, 100.6, 100.8, 101.0, 101.05];
        $levels = (new LevelDetector)->detect(array_map(fn ($p, $i) => $this->swing($i, $p), $prices, array_keys($prices)), tolerance: 0.5);

        $this->assertCount(1, $levels);
        $this->assertSame(6, $levels[0]->touches());
        $this->assertEqualsWithDelta(101.05, $levels[0]->zoneHigh, 1e-9);
    }

    public function test_breakout_then_pullback_into_zone_that_holds_is_a_retest(): void
    {
        $level = $this->level(99.5, 100.5);
        // below → close 101 (breakout) → 102 (clear of zone) → wick to 100.3, close 101 (retest) → 103
        (new BreakoutDetector)->scan($this->series([98, 99, 101, 102, [101, 100.3], 103]), $level);

        $this->assertSame([LevelEvent::BREAKOUT, LevelEvent::RETEST], array_map(fn ($e) => $e->type, $level->events));
        $this->assertSame([1, 1], array_map(fn ($e) => $e->direction, $level->events));
        $this->assertSame([2, 4], array_map(fn ($e) => $e->index, $level->events));
        $this->assertSame(1, $level->lastSide);
    }

    public function test_the_breakout_candle_follow_through_is_not_a_retest(): void
    {
        $level = $this->level(99.5, 100.5);
        // The bar after the breakout still has its low in the zone: price never cleared it, so no retest.
        (new BreakoutDetector)->scan($this->series([98, 99, 100.6, [101.5, 100.4], 103, 104]), $level);

        $this->assertSame([LevelEvent::BREAKOUT], array_map(fn ($e) => $e->type, $level->events));
    }

    public function test_close_back_on_the_original_side_is_a_failed_breakout_and_cancels_the_retest(): void
    {
        $level = $this->level(99.5, 100.5);
        // breakout up, clear, retest (close 100.8), then close back below 99.5 within the window
        (new BreakoutDetector)->scan($this->series([98, 99, 101, 102, [100.8, 100.2], 99, 98]), $level);

        $this->assertSame([LevelEvent::BREAKOUT, LevelEvent::FAILED], array_map(fn ($e) => $e->type, $level->events));
        $this->assertSame(1, $level->events[1]->direction); // the failed breakout was upward
        $this->assertSame(-1, $level->lastSide);
        $this->assertSame(Level::RESISTANCE, $level->role(98.0));
    }

    public function test_after_the_window_a_move_back_is_a_new_breakout(): void
    {
        $level = $this->level(99.5, 100.5);
        $closes = array_merge([98, 101], array_fill(0, 5, 103), [99]);
        (new BreakoutDetector)->scan($this->series($closes), $level, retestWindow: 3);

        $this->assertSame([LevelEvent::BREAKOUT, LevelEvent::BREAKOUT], array_map(fn ($e) => $e->type, $level->events));
        $this->assertSame([1, -1], array_map(fn ($e) => $e->direction, $level->events));
    }

    public function test_role_inside_the_zone_follows_the_side_price_came_from(): void
    {
        $level = $this->level(99.5, 100.5);
        (new BreakoutDetector)->scan($this->series([102, 101, 100]), $level);

        $this->assertTrue($level->contains(100.0));
        $this->assertSame(Level::SUPPORT, $level->role(100.0));
        $this->assertSame([], $level->events);
    }
}
