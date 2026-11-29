<?php

namespace App\Actions;

use App\Enums\SubscriptionPlan;
use App\Enums\SubscriptionStatus;
use App\Models\Plan;
use App\Models\RiskSetting;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Creates the records every account needs: a Free subscription and default
 * risk rules. Idempotent, so it is safe to call more than once.
 */
class ProvisionNewUser
{
    public function handle(User $user): void
    {
        DB::transaction(function () use ($user) {
            if (! Subscription::query()->ownedBy($user)->exists()) {
                $subscription = new Subscription([
                    'plan' => SubscriptionPlan::Free,
                    'status' => SubscriptionStatus::Active,
                    'price' => '0.00',
                    'currency' => Plan::forSlug(SubscriptionPlan::Free)?->currency ?? 'USD',
                    'current_period_start' => now(),
                ]);
                $subscription->user_id = $user->getKey();
                $subscription->save();
            }

            $hasDefault = RiskSetting::query()->ownedBy($user)->whereNull('trading_account_id')->exists();
            if (! $hasDefault) {
                $risk = new RiskSetting;
                $risk->user_id = $user->getKey();
                $risk->save();
            }
        });
    }
}
