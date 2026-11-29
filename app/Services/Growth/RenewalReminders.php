<?php

namespace App\Services\Growth;

use App\Enums\PaymentRequestStatus;
use App\Enums\SubscriptionPlan;
use App\Enums\SubscriptionStatus;
use App\Models\EmailLog;
use App\Models\PaymentRequest;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\RenewalReminder;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Emails a reminder N days before a paid plan ends (plans never renew
 * automatically). Each subscription period gets each reminder at most once
 * (email_log). Users who opted out, are suspended, or already submitted a
 * payment waiting for review are skipped.
 */
class RenewalReminders
{
    public function send(?CarbonInterface $now = null): int
    {
        $now = Carbon::instance($now ?? now());
        $days = collect(config('tradepilot.notifications.renewal_reminder_days', [7, 1]))->map(fn ($d) => (int) $d)->filter()->sortDesc()->values();
        if ($days->isEmpty()) {
            return 0;
        }
        $sent = 0;

        Subscription::query()->withoutGlobalScopes()
            ->where('status', SubscriptionStatus::Active->value)
            ->where('plan', '!=', SubscriptionPlan::Free->value)
            ->whereNotNull('current_period_end')
            ->whereBetween('current_period_end', [$now, $now->copy()->addDays($days->first())])
            ->orderBy('id')
            ->each(function (Subscription $subscription) use ($now, $days, &$sent) {
                $left = (int) ceil($now->diffInSeconds($subscription->current_period_end) / 86400);
                if (! $days->contains($left)) {
                    return;
                }
                $user = User::query()->find($subscription->user_id);
                if (! $user || ! $user->product_emails || $user->isSuspended()) {
                    return;
                }
                $pending = PaymentRequest::query()->ownedBy($user)->where('status', PaymentRequestStatus::Pending->value)->exists();
                if ($pending) {
                    return;
                }
                $key = $subscription->id.'|'.$subscription->current_period_end->format('Y-m-d H:i').'|'.$left;
                if (! EmailLog::claim($user->id, 'renewal_reminder', $key)) {
                    return;
                }
                $user->notify(new RenewalReminder($subscription, $left));
                $sent++;
            });

        return $sent;
    }
}
