<?php

namespace App\Enums;

use Carbon\CarbonImmutable;

enum CoachPeriod: string
{
    case Weekly = 'weekly';
    case Monthly = 'monthly';

    public function label(): string
    {
        return $this === self::Weekly ? 'Weekly' : 'Monthly';
    }

    /**
     * First day of the period containing $day (weeks start on Monday).
     */
    public function start(CarbonImmutable $day): CarbonImmutable
    {
        return $this === self::Weekly ? $day->startOfWeek(CarbonImmutable::MONDAY)->startOfDay() : $day->startOfMonth()->startOfDay();
    }

    /**
     * Last day (inclusive) of the period that starts on $start.
     */
    public function end(CarbonImmutable $start): CarbonImmutable
    {
        return $this === self::Weekly ? $start->addDays(6) : $start->endOfMonth()->startOfDay();
    }

    public function previousStart(CarbonImmutable $start): CarbonImmutable
    {
        return $this === self::Weekly ? $start->subWeek() : $start->subMonthNoOverflow()->startOfMonth();
    }

    public function title(CarbonImmutable $start): string
    {
        return $this === self::Weekly
            ? 'Week of '.$start->format('d M Y')
            : $start->format('F Y');
    }
}
