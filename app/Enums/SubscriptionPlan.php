<?php

namespace App\Enums;

/** SaaS plans. Limits/prices live in config/tradepilot.php. */
enum SubscriptionPlan: string
{
    case Free = 'free';
    case Pro = 'pro';
    case Premium = 'premium';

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
