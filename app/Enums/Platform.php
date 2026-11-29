<?php

namespace App\Enums;

/**
 * Trading terminal. Only MT5 has an automated (read-only) bridge; MT4
 * accounts are supported through CSV statement import.
 */
enum Platform: string
{
    case Mt4 = 'mt4';
    case Mt5 = 'mt5';

    public function label(): string
    {
        return strtoupper($this->value);
    }

    /**
     * @return list<ConnectorType>
     */
    public function connectors(): array
    {
        return match ($this) {
            self::Mt5 => [ConnectorType::Mt5, ConnectorType::ExnessApi, ConnectorType::Csv],
            self::Mt4 => [ConnectorType::Csv],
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
