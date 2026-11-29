<?php

namespace App\Services\Admin;

use App\Enums\BillingCycle;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentRequestStatus;
use App\Enums\SubscriptionPlan;
use App\Enums\SubscriptionStatus;
use App\Models\Invoice;
use App\Models\PaymentRequest;
use App\Models\Scopes\OwnedByAuthenticatedUserScope;
use App\Models\Subscription;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Platform-wide figures for the admin area. Every number comes from the
 * database; money is summed per currency with exact decimals and never mixed
 * across currencies. Complimentary plans never count as revenue.
 */
class AdminMetrics
{
    public static function subscriptions(): Builder
    {
        return Subscription::query()->withoutGlobalScope(OwnedByAuthenticatedUserScope::class);
    }

    public static function invoices(): Builder
    {
        return Invoice::query()->withoutGlobalScope(OwnedByAuthenticatedUserScope::class);
    }

    public static function paymentRequests(): Builder
    {
        return PaymentRequest::query()->withoutGlobalScope(OwnedByAuthenticatedUserScope::class);
    }

    /**
     * Ids of each user's current subscription (latest active or trialing).
     */
    public static function currentSubscriptionIds(): Builder
    {
        return self::subscriptions()
            ->selectRaw('MAX(id)')
            ->whereIn('status', [SubscriptionStatus::Active->value, SubscriptionStatus::Trialing->value])
            ->groupBy('user_id');
    }

    /**
     * Current subscription of each given user, keyed by user id.
     *
     * @param  list<int>  $userIds
     * @return Collection<int, Subscription>
     */
    public static function currentSubscriptions(array $userIds)
    {
        return self::subscriptions()->whereIn('id', self::currentSubscriptionIds())->whereIn('user_id', $userIds)->get()->keyBy('user_id');
    }

    /**
     * @return array{total: int, new_30d: int, suspended: int, admins: int}
     */
    public function users(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();

        return [
            'total' => User::query()->count(),
            'new_30d' => User::query()->where('created_at', '>=', $now->subDays(30))->count(),
            'suspended' => User::query()->whereNotNull('suspended_at')->count(),
            'admins' => User::query()->where('is_admin', true)->count(),
        ];
    }

    /**
     * Users per plan, counting each user's current (latest active) subscription.
     *
     * @return array<string, int> plan slug => users
     */
    public function planDistribution(): array
    {
        $counts = self::subscriptions()->whereIn('id', self::currentSubscriptionIds())
            ->selectRaw('plan, COUNT(*) as users')->groupBy('plan')->pluck('users', 'plan')->all();

        $out = [];
        foreach (SubscriptionPlan::cases() as $plan) {
            $out[$plan->value] = (int) ($counts[$plan->value] ?? 0);
        }
        // Users without any active subscription are on Free.
        $out[SubscriptionPlan::Free->value] += max(0, User::query()->count() - array_sum($out));

        return $out;
    }

    /**
     * Monthly recurring revenue of running paid plans: monthly price, or
     * yearly price / 12. Per currency, 2 decimals.
     *
     * @return array<string, string>
     */
    public function mrr(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $rows = self::subscriptions()
            ->where('status', SubscriptionStatus::Active->value)
            ->where('plan', '!=', SubscriptionPlan::Free->value)
            ->where(fn ($q) => $q->whereNull('provider')->orWhere('provider', '!=', 'complimentary'))
            ->where('current_period_end', '>', $now)
            ->get(['price', 'currency', 'billing_cycle']);

        $sum = [];
        foreach ($rows as $row) {
            $monthly = BigDecimal::of((string) $row->price);
            if ($row->billing_cycle === BillingCycle::Yearly) {
                $monthly = $monthly->dividedBy(12, 6, RoundingMode::HALF_UP);
            }
            $sum[$row->currency] = ($sum[$row->currency] ?? BigDecimal::zero())->plus($monthly);
        }

        return array_map(fn (BigDecimal $v) => (string) $v->toScale(2, RoundingMode::HALF_UP), $sum);
    }

    /**
     * Number of users with a running paid (non-complimentary) plan.
     */
    public function payingCustomers(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();

        return self::subscriptions()
            ->where('status', SubscriptionStatus::Active->value)
            ->where('plan', '!=', SubscriptionPlan::Free->value)
            ->where(fn ($q) => $q->whereNull('provider')->orWhere('provider', '!=', 'complimentary'))
            ->where('current_period_end', '>', $now)
            ->distinct()->count('user_id');
    }

    /**
     * Paid invoice totals between two instants, per currency.
     *
     * @return array<string, array{amount: string, count: int}>
     */
    public function revenue(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = self::invoices()
            ->where('status', InvoiceStatus::Paid->value)
            ->where('paid_at', '>=', $from)->where('paid_at', '<', $to)
            ->get(['total', 'currency']);

        $out = [];
        foreach ($rows as $row) {
            $current = $out[$row->currency] ?? ['amount' => BigDecimal::zero(), 'count' => 0];
            $out[$row->currency] = ['amount' => $current['amount']->plus((string) $row->total), 'count' => $current['count'] + 1];
        }
        ksort($out);

        return array_map(fn ($v) => ['amount' => (string) $v['amount']->toScale(2), 'count' => $v['count']], $out);
    }

    /**
     * Revenue per calendar month (in the given time zone) for the last N months.
     *
     * @return array{labels: list<string>, series: array<string, list<float>>, totals: array<string, list<string>>}
     */
    public function monthlyRevenue(string $timezone, int $months = 12, ?CarbonImmutable $now = null): array
    {
        $now = ($now ?? CarbonImmutable::now())->setTimezone($timezone);
        $start = $now->startOfMonth()->subMonths($months - 1);
        $keys = [];
        for ($i = 0; $i < $months; $i++) {
            $keys[] = $start->addMonths($i)->format('Y-m');
        }

        $rows = self::invoices()
            ->where('status', InvoiceStatus::Paid->value)
            ->where('paid_at', '>=', $start->utc())
            ->get(['total', 'currency', 'paid_at']);

        $sums = [];
        foreach ($rows as $row) {
            $key = $row->paid_at->copy()->setTimezone($timezone)->format('Y-m');
            if (! in_array($key, $keys, true)) {
                continue;
            }
            $sums[$row->currency][$key] = ($sums[$row->currency][$key] ?? BigDecimal::zero())->plus((string) $row->total);
        }
        ksort($sums);

        $totals = [];
        foreach ($sums as $currency => $byMonth) {
            $totals[$currency] = array_map(fn ($k) => (string) ($byMonth[$k] ?? BigDecimal::zero())->toScale(2), $keys);
        }

        return [
            'labels' => array_map(fn ($k) => CarbonImmutable::createFromFormat('!Y-m', $k, $timezone)->format('M Y'), $keys),
            'series' => array_map(fn ($list) => array_map('floatval', $list), $totals),
            'totals' => $totals,
        ];
    }

    /**
     * Revenue per plan between two instants, per currency.
     *
     * @return array<string, array<string, string>> currency => plan => amount
     */
    public function revenueByPlan(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = self::invoices()
            ->where('status', InvoiceStatus::Paid->value)
            ->where('paid_at', '>=', $from)->where('paid_at', '<', $to)
            ->get(['total', 'currency', 'plan']);
        $out = [];
        foreach ($rows as $row) {
            $plan = $row->plan?->value ?? 'other';
            $out[$row->currency][$plan] = ($out[$row->currency][$plan] ?? BigDecimal::zero())->plus((string) $row->total);
        }

        return array_map(fn ($plans) => array_map(fn (BigDecimal $v) => (string) $v->toScale(2), $plans), $out);
    }

    /**
     * @return array{count: int, amounts: array<string, string>}
     */
    public function pendingPayments(): array
    {
        $rows = self::paymentRequests()->where('status', PaymentRequestStatus::Pending->value)->get(['amount', 'currency']);
        $amounts = [];
        foreach ($rows as $row) {
            $amounts[$row->currency] = ($amounts[$row->currency] ?? BigDecimal::zero())->plus((string) $row->amount);
        }

        return ['count' => $rows->count(), 'amounts' => array_map(fn ($v) => (string) $v->toScale(2), $amounts)];
    }

    /**
     * Paid plans that end within the next N days (manual renewal needed).
     */
    public function expiringSoon(int $days = 7, ?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();

        return self::subscriptions()
            ->where('status', SubscriptionStatus::Active->value)
            ->where('plan', '!=', SubscriptionPlan::Free->value)
            ->whereBetween('current_period_end', [$now, $now->addDays($days)])
            ->count();
    }
}
