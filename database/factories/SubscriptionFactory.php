<?php

namespace Database\Factories;

use App\Enums\BillingCycle;
use App\Enums\SubscriptionPlan;
use App\Enums\SubscriptionStatus;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Subscription> */
class SubscriptionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'plan' => SubscriptionPlan::Free,
            'status' => SubscriptionStatus::Active,
            'price' => '0.00',
            'currency' => 'USD',
            'current_period_start' => now(),
        ];
    }

    public function pro(): static
    {
        return $this->state([
            'plan' => SubscriptionPlan::Pro,
            'billing_cycle' => BillingCycle::Monthly,
            'price' => config('tradepilot.plans.pro.price.monthly'),
            'current_period_start' => now()->startOfMonth(),
            'current_period_end' => now()->startOfMonth()->addMonth(),
        ]);
    }
}
