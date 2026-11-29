<?php

namespace App\Enums;

/** Live or demo trading account. */
enum AccountType: string
{
    case Live = 'live';
    case Demo = 'demo';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function label(): string
    {
        // Stored as "live"; shown to traders as "Real".
        return $this === self::Live ? 'Real' : 'Demo';
    }
}
