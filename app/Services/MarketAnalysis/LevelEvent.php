<?php

namespace App\Services\MarketAnalysis;

/** Something price did at a level on a given bar. */
final class LevelEvent
{
    /** A close beyond the zone after closing on the other side. */
    public const BREAKOUT = 'breakout';

    /** After a breakout, price came back into the zone and closed on the breakout side again. */
    public const RETEST = 'retest';

    /** After a breakout, price closed back on the original side (fakeout). */
    public const FAILED = 'failed_breakout';

    public function __construct(
        public readonly string $type,
        /** 1 = upward (bullish), -1 = downward (bearish) */
        public readonly int $direction,
        public readonly int $index,
        public readonly int $time,
        public readonly float $close,
    ) {}
}
