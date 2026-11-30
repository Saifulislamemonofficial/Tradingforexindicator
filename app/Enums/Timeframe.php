<?php

namespace App\Enums;

/** Candle timeframes accepted for market analysis (MT5 names). */
enum Timeframe: string
{
    case M5 = 'M5';
    case M15 = 'M15';
    case M30 = 'M30';
    case H1 = 'H1';
    case H4 = 'H4';
    case D1 = 'D1';
    case W1 = 'W1';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function seconds(): int
    {
        return match ($this) {
            self::M5 => 300,
            self::M15 => 900,
            self::M30 => 1800,
            self::H1 => 3600,
            self::H4 => 14400,
            self::D1 => 86400,
            self::W1 => 604800,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::M5 => '5 minutes',
            self::M15 => '15 minutes',
            self::M30 => '30 minutes',
            self::H1 => '1 hour',
            self::H4 => '4 hours',
            self::D1 => 'Daily',
            self::W1 => 'Weekly',
        };
    }
}
