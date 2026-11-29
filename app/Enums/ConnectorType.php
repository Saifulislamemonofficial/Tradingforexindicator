<?php

namespace App\Enums;

/** How a trading account receives data. Exness API is separate from MT5 and optional. */
enum ConnectorType: string
{
    case Mt5 = 'mt5';
    case ExnessApi = 'exness_api';
    case Csv = 'csv';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function label(): string
    {
        return (string) config("tradepilot.connectors.{$this->value}.label", $this->value);
    }
}
