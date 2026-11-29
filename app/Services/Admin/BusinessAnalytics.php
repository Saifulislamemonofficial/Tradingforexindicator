<?php

namespace App\Services\Admin;

use App\Enums\InvoiceStatus;
use App\Models\CouponRedemption;
use App\Models\FeedbackItem;
use App\Models\ReferralCommission;
use App\Models\Scopes\OwnedByAuthenticatedUserScope;
use App\Models\SupportTicket;
use App\Models\Trade;
use App\Models\TradingAccount;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * SaaS business metrics for the admin, all from database records.
 *
 * Definitions:
 *  - paying at instant T: the user has a paid invoice (total > 0, status
 *    paid) whose period covers T (period_start <= T < period_end)
 *  - churned in month M: paying at the start of M and not paying at its end
 *  - churn rate: churned ÷ paying at the start of M × 100
 *  - activated: the user added at least one trading account
 *  - converted: the user has at least one paid invoice
 *  - ARPPU: MRR ÷ paying customers, per currency
 * Money is per currency and never mixed.
 */
class BusinessAnalytics
{
    public function __construct(private readonly AdminMetrics $metrics) {}

    /**
     * @return array<string, mixed>
     */
    public function report(string $timezone, int $months = 6, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now($timezone);
        $now = $now->setTimezone($timezone);
        $first = $now->startOfMonth()->subMonths($months - 1);

        $invoices = AdminMetrics::invoices()->where('status', InvoiceStatus::Paid->value)->where('total', '>', 0)
            ->get(['id', 'user_id', 'total', 'discount', 'currency', 'paid_at', 'period_start', 'period_end']);

        $rows = [];
        for ($m = $first; $m->lessThanOrEqualTo($now); $m = $m->addMonth()) {
            $start = $m->startOfMonth();
            $end = $m->endOfMonth()->addSecond()->startOfMonth(); // next month start
            $endCap = $end->greaterThan($now) ? $now : $end;
            $signups = User::query()->whereBetween('created_at', [$start->utc(), $end->utc()->subSecond()])->pluck('id');

            $payingStart = $this->payingAt($invoices, $start);
            $payingEnd = $this->payingAt($invoices, $endCap);
            $churned = $payingStart->diff($payingEnd)->count();

            $monthInvoices = $invoices->filter(fn ($i) => $i->paid_at >= $start->utc() && $i->paid_at < $end->utc());

            $rows[] = [
                'month' => $start->format('Y-m'),
                'label' => $start->format('M Y'),
                'signups' => $signups->count(),
                'activated' => $signups->isEmpty() ? 0 : TradingAccount::query()->withoutGlobalScope(OwnedByAuthenticatedUserScope::class)->whereIn('user_id', $signups)->distinct()->count('user_id'),
                'converted' => $invoices->whereIn('user_id', $signups->all())->pluck('user_id')->unique()->count(),
                'paying_start' => $payingStart->count(),
                'paying_end' => $payingEnd->count(),
                'new_paying' => $payingEnd->diff($payingStart)->count(),
                'churned' => $churned,
                'churn_rate' => $payingStart->isEmpty() ? null : self::pct($churned, $payingStart->count()),
                'revenue' => $this->sumBy($monthInvoices, 'total'),
                'discounts' => $this->sumBy($monthInvoices, 'discount'),
            ];
        }

        $mrr = $this->metrics->mrr();
        $paying = $this->metrics->payingCustomers();

        return [
            'months' => $rows,
            'funnel' => $this->funnel(),
            'mrr' => $mrr,
            'paying' => $paying,
            'arppu' => $paying === 0 ? [] : array_map(fn ($v) => (string) BigDecimal::of($v)->dividedBy($paying, 2, RoundingMode::HALF_UP), $mrr),
            'coupons' => $this->coupons(),
            'referrals' => $this->referrals(),
            'support' => $this->support($now),
            'feedback' => FeedbackItem::query()->whereIn('status', ['open', 'planned', 'in_progress'])->orderByDesc('votes_count')->limit(5)->get(['id', 'title', 'votes_count', 'status']),
        ];
    }

    /**
     * @return array{users: int, verified: int, activated: int, journaling: int, converted: int}
     */
    public function funnel(): array
    {
        return [
            'users' => User::query()->count(),
            'verified' => User::query()->whereNotNull('email_verified_at')->count(),
            'activated' => TradingAccount::query()->withoutGlobalScope(OwnedByAuthenticatedUserScope::class)->distinct()->count('user_id'),
            'journaling' => Trade::query()->withoutGlobalScope(OwnedByAuthenticatedUserScope::class)->distinct()->count('user_id'),
            'converted' => AdminMetrics::invoices()->where('status', InvoiceStatus::Paid->value)->where('total', '>', 0)->distinct()->count('user_id'),
        ];
    }

    /**
     * @return Collection<int, int> user ids
     */
    private function payingAt(Collection $invoices, CarbonImmutable $at): Collection
    {
        $t = $at->utc();

        return $invoices->filter(fn ($i) => $i->period_start <= $t && $i->period_end > $t)->pluck('user_id')->unique()->values();
    }

    /**
     * @return array<string, string>
     */
    private function sumBy(Collection $rows, string $field): array
    {
        $out = [];
        foreach ($rows as $row) {
            $out[$row->currency] = ($out[$row->currency] ?? BigDecimal::zero())->plus((string) ($row->{$field} ?? '0'));
        }

        return array_map(fn (BigDecimal $v) => (string) $v->toScale(2, RoundingMode::HALF_UP), $out);
    }

    /**
     * @return array{redeemed: int, pending: int, discount: array<string, string>}
     */
    private function coupons(): array
    {
        $q = fn () => CouponRedemption::query()->withoutGlobalScopes();

        return [
            'redeemed' => $q()->where('status', 'redeemed')->count(),
            'pending' => $q()->where('status', 'reserved')->count(),
            'discount' => $this->sumBy($q()->where('status', 'redeemed')->get(['discount', 'currency']), 'discount'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function referrals(): array
    {
        $commissions = ReferralCommission::query()->withoutGlobalScope(OwnedByAuthenticatedUserScope::class)->get(['status', 'amount', 'invoice_total', 'currency', 'referred_user_id']);
        $live = $commissions->where('status', '!=', 'void');
        $byStatus = [];
        foreach ($commissions->groupBy('status') as $status => $rows) {
            $byStatus[$status] = $this->sumBy($rows, 'amount');
        }

        return [
            'signups' => User::query()->whereNotNull('referred_by')->count(),
            'paying' => $live->pluck('referred_user_id')->unique()->count(),
            'revenue' => $this->sumBy($live, 'invoice_total'),
            'commissions' => $byStatus,
        ];
    }

    /**
     * @return array{open: int, waiting_hours: ?string, median_first_response_hours: ?string, last_30_days: int}
     */
    private function support(CarbonImmutable $now): array
    {
        $q = fn () => SupportTicket::query()->withoutGlobalScope(OwnedByAuthenticatedUserScope::class);
        $responses = $q()->whereNotNull('first_response_at')->where('created_at', '>=', $now->subDays(30)->utc())->get(['created_at', 'first_response_at'])
            ->map(fn ($t) => $t->created_at->diffInMinutes($t->first_response_at))->sort()->values();
        $oldestOpen = $q()->where('status', 'open')->min('last_reply_at');

        return [
            'open' => $q()->where('status', 'open')->count(),
            'waiting_hours' => $oldestOpen ? (string) BigDecimal::of((int) CarbonImmutable::parse($oldestOpen, 'UTC')->diffInMinutes($now->utc()))->dividedBy(60, 1, RoundingMode::HALF_UP) : null,
            'median_first_response_hours' => $responses->isEmpty() ? null : (string) BigDecimal::of((string) $responses->median())->dividedBy(60, 1, RoundingMode::HALF_UP),
            'last_30_days' => $q()->where('created_at', '>=', $now->subDays(30)->utc())->count(),
        ];
    }

    private static function pct(int $a, int $b): string
    {
        return (string) BigDecimal::of($a * 100)->dividedBy($b, 2, RoundingMode::HALF_UP);
    }
}
