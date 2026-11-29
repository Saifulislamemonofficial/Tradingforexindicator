<?php

namespace App\Enums;

/** Major FX trading sessions. */
enum MarketSession: string
{
    case Asian = 'asian';
    case London = 'london';
    case NewYork = 'new_york';
    case LondonNewYorkOverlap = 'london_new_york_overlap';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function label(): string
    {
        return ucwords(str_replace('_', ' ', $this->value));
    }
}
