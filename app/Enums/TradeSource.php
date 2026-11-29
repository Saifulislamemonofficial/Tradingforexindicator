<?php

namespace App\Enums;

/** Where a trade record came from. */
enum TradeSource: string
{
    case Mt5 = 'mt5';
    case ExnessApi = 'exness_api';
    case Csv = 'csv';
    case Manual = 'manual';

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
