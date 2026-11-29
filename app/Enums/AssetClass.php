<?php

namespace App\Enums;

enum AssetClass: string
{
    case Forex = 'forex';
    case Metal = 'metal';
    case Crypto = 'crypto';
    case Index = 'index';

    public function label(): string
    {
        return match ($this) {
            self::Forex => 'Forex',
            self::Metal => 'Metals (XAUUSD)',
            self::Crypto => 'Crypto',
            self::Index => 'Indices',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
