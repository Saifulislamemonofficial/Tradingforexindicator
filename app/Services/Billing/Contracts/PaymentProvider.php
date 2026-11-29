<?php

namespace App\Services\Billing\Contracts;

use App\Enums\BillingCycle;
use App\Models\Plan;

/**
 * A way for customers to pay for a plan.
 *
 * Rules every driver must follow:
 *  - A plan is activated only through SubscriptionManager::activatePaidPlan(),
 *    and only after the payment is confirmed by a trusted source: an admin
 *    who verified it (offline) or a provider webhook whose signature was
 *    verified (online drivers). Returning from a checkout page never counts.
 *  - Never store card numbers or wallet PINs.
 */
interface PaymentProvider
{
    public function key(): string;

    public function label(): string;

    /** Whether customers can pay right now (configured and enabled). */
    public function isAvailable(): bool;

    /** False for offline payments: an admin has to verify each one. */
    public function confirmsAutomatically(): bool;

    /** Where the customer goes to pay for this plan and cycle. */
    public function checkoutUrl(Plan $plan, BillingCycle $cycle): string;
}
