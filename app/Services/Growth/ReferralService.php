<?php

namespace App\Services\Growth;

use App\Models\Invoice;
use App\Models\ReferralCommission;
use App\Models\User;
use App\Notifications\CommissionEarned;
use App\Services\ActivityLogger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Referral / affiliate programme.
 *
 *  - A visitor who opens /r/{code} gets a cookie; if they register within
 *    the cookie period, the code's owner becomes their referrer.
 *  - Commission is earned only from paid invoices (an admin approved a
 *    verified payment) of referred users, for N months after sign-up.
 *    Complimentary plans and zero-value invoices earn nothing.
 *  - Commissions are held for hold_days, then an admin approves them and
 *    records the payout (paid by hand, with a reference). Nothing is paid
 *    automatically.
 */
class ReferralService
{
    public function __construct(private readonly ActivityLogger $logger) {}

    public function enabled(): bool
    {
        return (bool) config('tradepilot.referrals.enabled', true);
    }

    /**
     * Link a newly registered user to the owner of a referral code.
     */
    public function attach(User $user, ?string $code): void
    {
        if (! $this->enabled() || ! $code || $user->referred_by) {
            return;
        }
        $referrer = User::query()->where('referral_code', strtoupper(trim($code)))->first();
        if (! $referrer || $referrer->is($user) || $referrer->isSuspended()) {
            return;
        }
        $user->forceFill(['referred_by' => $referrer->id, 'referred_at' => now()])->save();
        $this->logger->log('referral.signup', $referrer, $user, ['referred_user_id' => $user->id]);
    }

    /**
     * Called inside the payment approval transaction.
     */
    public function recordCommission(Invoice $invoice): ?ReferralCommission
    {
        if (! $this->enabled()) {
            return null;
        }
        $user = User::query()->find($invoice->user_id);
        if (! $user?->referred_by || ! $user->referred_at) {
            return null;
        }
        $months = (int) config('tradepilot.referrals.months', 12);
        if ($months > 0 && $user->referred_at->copy()->addMonthsNoOverflow($months)->isBefore($invoice->paid_at ?? now())) {
            return null;
        }
        $total = BigDecimal::of((string) $invoice->total);
        if (! $total->isPositive()) {
            return null;
        }
        $rate = BigDecimal::of((string) config('tradepilot.referrals.rate', '20.00'));
        $amount = $total->multipliedBy($rate)->dividedBy(100, 2, RoundingMode::HALF_UP);

        $commission = new ReferralCommission;
        $commission->forceFill([
            'user_id' => $user->referred_by,
            'referred_user_id' => $user->id,
            'invoice_id' => $invoice->id,
            'invoice_total' => (string) $total->toScale(2),
            'rate' => (string) $rate->toScale(2),
            'amount' => (string) $amount,
            'currency' => $invoice->currency,
            'status' => 'pending',
            'available_at' => now()->addDays((int) config('tradepilot.referrals.hold_days', 14)),
        ])->save();

        $referrer = User::query()->find($user->referred_by);
        $referrer?->notify(new CommissionEarned($commission));

        return $commission;
    }

    /**
     * When an invoice is refunded/voided its pending commission is voided.
     */
    public function void(ReferralCommission $commission, User $admin, string $note): void
    {
        $this->assertAdmin($admin);
        if ($commission->status === 'paid') {
            throw ValidationException::withMessages(['commission' => 'A paid commission cannot be voided.']);
        }
        $commission->forceFill(['status' => 'void', 'note' => $note, 'processed_by' => $admin->id])->save();
        $this->logger->log('admin.commission_voided', $admin, $commission, ['note' => $note]);
    }

    public function approve(ReferralCommission $commission, User $admin): void
    {
        $this->assertAdmin($admin);
        if ($commission->status !== 'pending') {
            throw ValidationException::withMessages(['commission' => 'Only commissions on hold can be approved.']);
        }
        if ($commission->available_at->isFuture()) {
            throw ValidationException::withMessages(['commission' => 'This commission is still in its hold period until '.$commission->available_at->format('d M Y').'.']);
        }
        $commission->forceFill(['status' => 'approved', 'approved_at' => now(), 'processed_by' => $admin->id])->save();
        $this->logger->log('admin.commission_approved', $admin, $commission, ['amount' => (string) $commission->amount]);
    }

    /**
     * Record that the admin paid out all approved commissions of one
     * referrer in one currency (bKash/bank transfer done by hand).
     *
     * @return Collection<int, ReferralCommission>
     */
    public function markPaid(User $referrer, string $currency, User $admin, string $reference): Collection
    {
        $this->assertAdmin($admin);

        return DB::transaction(function () use ($referrer, $currency, $admin, $reference) {
            $rows = ReferralCommission::query()->ownedBy($referrer)->where('currency', $currency)
                ->where('status', 'approved')->lockForUpdate()->get();
            $total = $rows->reduce(fn (BigDecimal $c, $r) => $c->plus((string) $r->amount), BigDecimal::zero());
            if ($rows->isEmpty()) {
                throw ValidationException::withMessages(['commission' => 'There are no approved commissions to pay.']);
            }
            if ($total->isLessThan((string) config('tradepilot.referrals.min_payout', '10.00'))) {
                throw ValidationException::withMessages(['commission' => 'The approved total is below the minimum payout.']);
            }
            foreach ($rows as $row) {
                $row->forceFill(['status' => 'paid', 'paid_at' => now(), 'payout_reference' => $reference, 'processed_by' => $admin->id])->save();
            }
            $this->logger->log('admin.commissions_paid', $admin, $referrer, [
                'currency' => $currency, 'total' => (string) $total->toScale(2), 'count' => $rows->count(), 'reference' => $reference,
            ]);

            return $rows;
        });
    }

    /**
     * Totals per status and currency for one referrer.
     *
     * @return array<string, array<string, string>> currency => status => amount
     */
    public function totals(User $referrer): array
    {
        $out = [];
        ReferralCommission::query()->ownedBy($referrer)
            ->selectRaw('currency, status, SUM(amount) as total')->groupBy('currency', 'status')->get()
            ->each(function ($row) use (&$out) {
                $out[$row->currency][$row->status] = (string) BigDecimal::of((string) $row->total)->toScale(2, RoundingMode::HALF_UP);
            });

        return $out;
    }

    private function assertAdmin(User $admin): void
    {
        if (! $admin->is_admin) {
            throw new AuthorizationException('Only administrators can manage commissions.');
        }
    }
}
