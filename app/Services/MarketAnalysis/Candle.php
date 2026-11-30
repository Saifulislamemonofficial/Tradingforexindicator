<?php

namespace App\Services\MarketAnalysis;

use InvalidArgumentException;

/**
 * One OHLC bar. Time is the bar's open time as a UTC unix timestamp.
 * Prices are floats here because detection only compares and averages
 * them; money values are always computed with BigDecimal (PositionSizer).
 */
final class Candle
{
    public function __construct(
        public readonly int $time,
        public readonly float $open,
        public readonly float $high,
        public readonly float $low,
        public readonly float $close,
        public readonly int $volume = 0,
    ) {
        if ($high < $low || $high < max($open, $close) || $low > min($open, $close)) {
            throw new InvalidArgumentException("Invalid candle at {$time}: high/low do not contain open/close.");
        }
    }

    /**
     * @param  array{0:int|string,1:float|string,2:float|string,3:float|string,4:float|string,5?:int|string}  $row  time, open, high, low, close, volume
     */
    public static function fromRow(array $row): self
    {
        return new self((int) $row[0], (float) $row[1], (float) $row[2], (float) $row[3], (float) $row[4], (int) ($row[5] ?? 0));
    }

    public function range(): float
    {
        return $this->high - $this->low;
    }
}
