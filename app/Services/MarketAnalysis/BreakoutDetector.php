<?php

namespace App\Services\MarketAnalysis;

/**
 * Walks the candles through one zone and records what happened, by closes:
 *
 *  - breakout: a close beyond the zone after the last close outside the
 *    zone was on the other side;
 *  - retest:   within `retestWindow` bars after a breakout, price first
 *    trades clear of the zone (a whole bar beyond it), then comes back into
 *    the zone (low ≤ top for an upward break) and closes on the breakout
 *    side again: the old resistance acted as support (or the reverse);
 *  - failed breakout: within the window, price closes back on the original
 *    side (this also cancels a retest seen before it). It is not counted as
 *    a new breakout in the other direction.
 *
 * A breakout with neither inside the window simply moved away.
 */
final class BreakoutDetector
{
    /**
     * @param  list<Candle>  $candles
     */
    public function scan(array $candles, Level $level, int $retestWindow = 20): void
    {
        $events = [];
        $state = 0;
        $pending = null;

        foreach ($candles as $i => $c) {
            $side = $c->close > $level->zoneHigh ? 1 : ($c->close < $level->zoneLow ? -1 : 0);

            if ($pending !== null && $i - $pending['index'] > $retestWindow) {
                $pending = null;
            }

            if ($pending !== null) {
                $dir = $pending['dir'];
                if ($side === -$dir) {
                    // Closed back on the original side: the breakout failed,
                    // even if it looked retested before.
                    if ($pending['retest'] !== null) {
                        unset($events[$pending['retest']]);
                        $events = array_values($events);
                    }
                    $events[] = new LevelEvent(LevelEvent::FAILED, $dir, $i, $c->time, $c->close);
                    $pending = null;
                    $state = $side;

                    continue;
                }

                if ($pending['retest'] === null) {
                    $inZone = $dir === 1 ? $c->low <= $level->zoneHigh : $c->high >= $level->zoneLow;
                    if ($pending['cleared'] && $inZone) {
                        $pending['touched'] = true;
                    }
                    if (! $inZone) {
                        $pending['cleared'] = true;
                    }
                    if ($pending['touched'] && $side === $dir) {
                        $events[] = new LevelEvent(LevelEvent::RETEST, $dir, $i, $c->time, $c->close);
                        $pending['retest'] = array_key_last($events);
                    }
                }
            }

            if ($side !== 0 && $state !== 0 && $side !== $state) {
                $events[] = new LevelEvent(LevelEvent::BREAKOUT, $side, $i, $c->time, $c->close);
                $pending = ['dir' => $side, 'index' => $i, 'touched' => false, 'cleared' => false, 'retest' => null];
            }

            if ($side !== 0) {
                $state = $side;
            }
        }

        $level->events = $events;
        $level->lastSide = $state;
    }
}
