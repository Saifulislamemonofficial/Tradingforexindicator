<?php

namespace App\Enums;

/** Position side. */
enum TradeDirection: string
{
    case Buy = 'buy';
    case Sell = 'sell';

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
