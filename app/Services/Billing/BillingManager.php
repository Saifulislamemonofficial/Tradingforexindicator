<?php

namespace App\Services\Billing;

use App\Services\Billing\Contracts\PaymentProvider;
use App\Services\Billing\Providers\OfflinePaymentProvider;
use InvalidArgumentException;

/**
 * Resolves the configured payment provider (config tradepilot.billing.provider).
 * To add an online provider, implement PaymentProvider, register it here and
 * activate plans only from its verified webhook (see docs/BILLING.md).
 */
class BillingManager
{
    /** @var array<string, class-string<PaymentProvider>> */
    private const DRIVERS = [
        'offline' => OfflinePaymentProvider::class,
    ];

    public function provider(?string $key = null): PaymentProvider
    {
        $key ??= config('tradepilot.billing.provider', 'offline');
        $class = self::DRIVERS[$key] ?? throw new InvalidArgumentException("Unknown billing provider [{$key}].");

        return app($class);
    }
}
