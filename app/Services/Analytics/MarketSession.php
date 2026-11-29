<?php

namespace App\Services\Analytics;

use DateTimeInterface;

/**
 * Forex market session of a trade, from its open time in UTC.
 * Fixed UTC windows (daylight saving time is not shifted):
 *   Asia 00–07, London 07–12, London/New York overlap 12–16,
 *   New York 16–21, Off hours 21–24.
 */
enum MarketSession: string
{
    case Asia = 'asia';
    case London = 'london';
    case Overlap = 'overlap';
    case NewYork = 'new_york';
    case OffHours = 'off_hours';

    public static function forTime(DateTimeInterface $time): self
    {
        $hour = (int) (clone $time)->setTimezone(new \DateTimeZone('UTC'))->format('G');

        return match (true) {
            $hour < 7 => self::Asia,
            $hour < 12 => self::London,
            $hour < 16 => self::Overlap,
            $hour < 21 => self::NewYork,
            default => self::OffHours,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Asia => 'Asia (00–07 UTC)',
            self::London => 'London (07–12 UTC)',
            self::Overlap => 'London/NY overlap (12–16 UTC)',
            self::NewYork => 'New York (16–21 UTC)',
            self::OffHours => 'Off hours (21–24 UTC)',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::Asia => 'Asia',
            self::London => 'London',
            self::Overlap => 'LDN/NY',
            self::NewYork => 'New York',
            self::OffHours => 'Off hours',
        };
    }
}
