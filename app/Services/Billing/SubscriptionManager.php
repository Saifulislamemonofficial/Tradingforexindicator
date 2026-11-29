<?php

namespace App\Services\Billing;

use App\Enums\BillingCycle;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentRequestStatus;
use App\Enums\SubscriptionPlan;
use App\Enums\SubscriptionStatus;
use App\Models\Coupon;
use App\Models\Invoice;
use App\Models\PaymentRequest;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\PaymentApproved;
use App\Notifications\PaymentRejected;
use App\Notifications\PlanExpired;
use App\Services\ActivityLogger;
use App\Services\Growth\CouponService;
use App\Services\Growth\ReferralService;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The only place that changes a user's plan.
 *
 * Paid plans are activated exclusively by activatePaidPlan(), which is
 * called after a payment has been confirmed by a trusted source (an admin
 * approving a verified offline payment). It always writes a paid invoice.
 */
class SubscriptionManager
{
    public const PROVIDER_COMPLIMENTARY = 'complimentary';

    public function __construct(
        private readonly ActivityLogger $logger,
        private readonly CouponService $coupons,
        private readonly ReferralService $referrals,
    ) {}

    public function currentPlan(User $user): Plan
    {
        $slug = $user->subscription?->plan ?? SubscriptionPlan::Free;

        return Plan::forSlug($slug) ?? Plan::forSlug(SubscriptionPlan::Free);
    }

    /**
     * Admin approves an offline payment after checking the money arrived.
     */
    public function approve(PaymentRequest $request, User $admin, ?string $note = null): Invoice
    {
        $this->assertAdmin($admin);

        return DB::transaction(function () use ($request, $admin, $note) {
            /** @var PaymentRequest $locked */
            $locked = PaymentRequest::query()->withoutGlobalScopes()->whereKey($request->getKey())->lockForUpdate()->firstOrFail();
            if (! $locked->isPending()) {
                throw ValidationException::withMessages(['request' => 'This payment has already been reviewed.']);
            }
            $user = User::query()->findOrFail($locked->user_id);
            $plan = Plan::forSlug($locked->plan) ?? throw ValidationException::withMessages(['request' => 'Unknown plan.']);

            $invoice = $this->activatePaidPlan(
                $user, $plan, $locked->billing_cycle, (string) $locked->amount, $locked->currency,
                provider: 'offline',
                reference: $locked->public_id,
                description: sprintf('%s plan, %s (%s %s)', $plan->name, strtolower($locked->billing_cycle->label()), $locked->methodLabel(), $locked->reference),
                listPrice: $locked->list_price !== null ? (string) $locked->list_price : null,
                discount: (string) ($locked->discount ?? '0.00'),
                couponCode: $locked->coupon_id ? Coupon::query()->whereKey($locked->coupon_id)->value('code') : null,
            );
            $this->coupons->redeem($locked, $invoice);
            $this->referrals->recordCommission($invoice);

            $locked->forceFill([
                'status' => PaymentRequestStatus::Approved,
                'reviewed_by' => $admin->getKey(),
                'reviewed_at' => now(),
                'admin_note' => $note,
                'invoice_id' => $invoice->getKey(),
                'subscription_id' => $invoice->subscription_id,
            ])->save();

            $this->logger->log('admin.payment_approved', $admin, $locked, [
                'user_id' => $user->getKey(), 'invoice' => $invoice->number, 'amount' => (string) $invoice->total, 'currency' => $invoice->currency,
            ]);
            $user->notify(new PaymentApproved($invoice));

            return $invoice;
        });
    }

    public function reject(PaymentRequest $request, User $admin, string $reason): void
    {
        $this->assertAdmin($admin);

        DB::transaction(function () use ($request, $admin, $reason) {
            $locked = PaymentRequest::query()->withoutGlobalScopes()->whereKey($request->getKey())->lockForUpdate()->firstOrFail();
            if (! $locked->isPending()) {
                throw ValidationException::withMessages(['request' => 'This payment has already been reviewed.']);
            }
            $locked->forceFill([
                'status' => PaymentRequestStatus::Rejected,
                'reviewed_by' => $admin->getKey(),
                'reviewed_at' => now(),
                'admin_note' => $reason,
            ])->save();
            $this->coupons->release($locked);
            $this->logger->log('admin.payment_rejected', $admin, $locked, ['user_id' => $locked->user_id, 'reason' => $reason]);
            User::query()->find($locked->user_id)?->notify(new PaymentRejected($locked));
        });
    }

    /**
     * Starts or renews a paid plan and records the paid invoice. Callers must
     * have confirmed the payment; this method never checks money itself.
     */
    public function activatePaidPlan(
        User $user,
        Plan $plan,
        BillingCycle $cycle,
        string $amount,
        string $currency,
        string $provider,
        string $reference,
        string $description,
        ?string $listPrice = null,
        string $discount = '0.00',
        ?string $couponCode = null,
    ): Invoice {
        return DB::transaction(function () use ($user, $plan, $cycle, $amount, $currency, $provider, $reference, $description, $listPrice, $discount, $couponCode) {
            $current = Subscription::query()->ownedBy($user)
                ->whereIn('status', [SubscriptionStatus::Active->value, SubscriptionStatus::PastDue->value])
                ->where('plan', $plan->slug)
                ->where('provider', $provider)
                ->latest('id')
                ->lockForUpdate()
                ->first();

            // Renewal of the same plan: extend from the current end if it is still running.
            if ($current && $current->current_period_end && $current->current_period_end->isFuture()) {
                $start = $current->current_period_end->copy();
                $subscription = $current;
            } else {
                $start = now();
                $subscription = new Subscription;
                $subscription->user_id = $user->getKey();
                $subscription->current_period_start = $start;
            }
            $end = self::periodEnd($start, $cycle);

            $subscription->fill([
                'plan' => $plan->slugEnum(),
                'status' => SubscriptionStatus::Active,
                'billing_cycle' => $cycle,
                'price' => $amount,
                'currency' => $currency,
                'provider' => $provider,
                'current_period_end' => $end,
                'canceled_at' => null,
            ]);
            $subscription->save();

            $this->closeOthers($user, $subscription);

            $invoice = new Invoice;
            $invoice->forceFill([
                'user_id' => $user->getKey(),
                'subscription_id' => $subscription->getKey(),
                'number' => 'TMP-'.$reference,
                'provider' => $provider,
                'provider_invoice_id' => $reference,
                'status' => InvoiceStatus::Paid,
                'plan' => $plan->slugEnum(),
                'billing_cycle' => $cycle,
                'subtotal' => $listPrice ?? $amount,
                'discount' => $discount,
                'coupon_code' => $couponCode,
                'tax' => '0.00',
                'total' => $amount,
                'currency' => $currency,
                'description' => mb_substr($description, 0, 255),
                'period_start' => $start,
                'period_end' => $end,
                'paid_at' => now(),
            ])->save();
            $invoice->forceFill(['number' => sprintf('TP-%s-%06d', now()->format('Y'), $invoice->getKey())])->save();

            return $invoice;
        });
    }

    /**
     * Admin gives a plan for free (support, partners, testing). Recorded as
     * provider "complimentary"; it creates no invoice and no revenue.
     */
    public function grantComplimentary(User $user, Plan $plan, CarbonInterface $until, User $admin, ?string $note = null): Subscription
    {
        $this->assertAdmin($admin);
        if ($plan->isFree()) {
            throw ValidationException::withMessages(['plan' => 'Choose a paid plan.']);
        }
        if (! $until->isFuture()) {
            throw ValidationException::withMessages(['until' => 'The end date must be in the future.']);
        }

        return DB::transaction(function () use ($user, $plan, $until, $admin, $note) {
            $subscription = new Subscription([
                'plan' => $plan->slugEnum(),
                'status' => SubscriptionStatus::Active,
                'price' => '0.00',
                'currency' => $plan->currency,
                'provider' => self::PROVIDER_COMPLIMENTARY,
                'current_period_start' => now(),
                'current_period_end' => $until,
            ]);
            $subscription->user_id = $user->getKey();
            $subscription->granted_by = $admin->getKey();
            $subscription->notes = $note;
            $subscription->save();
            $this->closeOthers($user, $subscription);
            $this->logger->log('admin.plan_granted', $admin, $subscription, ['user_id' => $user->getKey(), 'plan' => $plan->slug, 'until' => $until->toDateString()]);

            return $subscription;
        });
    }

    /**
     * Admin ends a subscription now; the user falls back to Free.
     */
    public function end(Subscription $subscription, User $admin): void
    {
        $this->assertAdmin($admin);
        DB::transaction(function () use ($subscription, $admin) {
            $subscription->forceFill(['status' => SubscriptionStatus::Canceled, 'canceled_at' => now()])->save();
            $user = User::query()->findOrFail($subscription->user_id);
            $this->ensureFree($user);
            $this->logger->log('admin.subscription_ended', $admin, $subscription, ['user_id' => $user->getKey(), 'plan' => $subscription->plan->value]);
        });
    }

    /**
     * Paid or complimentary plans whose period ended more than the grace
     * period ago become expired, and the user goes back to Free.
     */
    public function expireLapsed(?CarbonInterface $now = null): int
    {
        $now ??= now();
        $cutoff = Carbon::instance($now)->subDays((int) config('tradepilot.billing.grace_days', 3));
        $count = 0;

        Subscription::query()->withoutGlobalScopes()
            ->whereIn('status', [SubscriptionStatus::Active->value, SubscriptionStatus::PastDue->value])
            ->where('plan', '!=', SubscriptionPlan::Free->value)
            ->whereNotNull('current_period_end')
            ->where('current_period_end', '<', $cutoff)
            ->orderBy('id')
            ->each(function (Subscription $subscription) use (&$count) {
                DB::transaction(function () use ($subscription) {
                    $subscription->forceFill(['status' => SubscriptionStatus::Expired])->save();
                    $user = User::query()->findOrFail($subscription->user_id);
                    $this->ensureFree($user);
                    $user->notify(new PlanExpired($subscription));
                });
                $count++;
            });

        return $count;
    }

    /**
     * Makes sure the user has an active subscription; creates Free if not.
     */
    public function ensureFree(User $user): void
    {
        $hasActive = Subscription::query()->ownedBy($user)
            ->whereIn('status', [SubscriptionStatus::Active->value, SubscriptionStatus::Trialing->value])
            ->exists();
        if ($hasActive) {
            return;
        }
        $free = new Subscription([
            'plan' => SubscriptionPlan::Free,
            'status' => SubscriptionStatus::Active,
            'price' => '0.00',
            'currency' => Plan::forSlug(SubscriptionPlan::Free)?->currency ?? 'USD',
            'current_period_start' => now(),
        ]);
        $free->user_id = $user->getKey();
        $free->save();
        $user->unsetRelation('subscription');
    }

    public static function periodEnd(CarbonInterface $start, BillingCycle $cycle): Carbon
    {
        $start = Carbon::instance($start);

        return $cycle === BillingCycle::Yearly ? $start->copy()->addYearNoOverflow() : $start->copy()->addMonthNoOverflow();
    }

    private function closeOthers(User $user, Subscription $keep): void
    {
        Subscription::query()->ownedBy($user)
            ->whereKeyNot($keep->getKey())
            ->whereIn('status', [SubscriptionStatus::Active->value, SubscriptionStatus::Trialing->value, SubscriptionStatus::PastDue->value])
            ->update(['status' => SubscriptionStatus::Canceled->value, 'canceled_at' => now(), 'updated_at' => now()]);
        $user->unsetRelation('subscription');
    }

    private function assertAdmin(User $admin): void
    {
        if (! $admin->is_admin) {
            throw new AuthorizationException('Only administrators can change subscriptions.');
        }
    }
}
