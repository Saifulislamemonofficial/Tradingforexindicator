<?php

namespace App\Enums;

/** When a chart screenshot was taken relative to the trade. */
enum ScreenshotType: string
{
    case Before = 'before';
    case During = 'during';
    case After = 'after';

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
