@php
    $th = 'px-3 py-2 text-left text-xs font-medium text-slate-500 dark:text-slate-400';
    $td = 'px-3 py-2 text-sm tabular-nums';
    $money = fn (array $byCur) => $byCur === [] ? '—' : collect($byCur)->map(fn ($v, $c) => \App\Support\Money::format($v, $c))->implode(' · ');
    $f = $r['funnel'];
@endphp
<div class="space-y-6">
    <x-ui.page-header title="Business analytics" description="Growth, conversion, churn, revenue, coupons, referrals and support, from real records. Money is shown per currency.">
        <x-slot:actions>
            <select wire:model.live="months" aria-label="Period" class="rounded-xl border-slate-300 text-sm dark:border-white/10 dark:bg-surface-850 dark:text-white">
                <option value="3">Last 3 months</option><option value="6">Last 6 months</option><option value="12">Last 12 months</option>
            </select>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4" data-business-kpis>
        <x-ui.stat-card label="MRR" :value="$money($r['mrr'])" icon="banknotes" empty="No paying customers" />
        <x-ui.stat-card label="Paying customers" :value="$r['paying']" icon="users" />
        <x-ui.stat-card label="ARPPU (per month)" :value="$r['arppu'] ? $money($r['arppu']) : null" icon="scale" empty="No paying customers" />
        <x-ui.stat-card label="Open tickets" :value="$r['support']['open']" icon="lifebuoy" :hint="$r['support']['waiting_hours'] !== null ? 'Oldest waiting '.$r['support']['waiting_hours'].' h' : null" />
    </div>

    <x-ui.card title="Funnel" subtitle="All users so far" data-funnel>
        @php $steps = ['users' => 'Signed up', 'verified' => 'Verified email', 'activated' => 'Added a trading account', 'journaling' => 'Has trades', 'converted' => 'Paid at least once']; @endphp
        <ul class="space-y-3">
            @foreach ($steps as $k => $label)
                @php $pct = $f['users'] ? round($f[$k] / $f['users'] * 100, 1) : 0; @endphp
                <li>
                    <div class="flex justify-between text-sm"><span>{{ $label }}</span><span class="tabular-nums font-medium">{{ $f[$k] }} <span class="text-xs text-slate-500">({{ $pct }}%)</span></span></div>
                    <div class="mt-1 h-2 overflow-hidden rounded-full bg-slate-100 dark:bg-white/10" role="presentation"><div class="h-full rounded-full bg-brand-500" style="width: {{ $pct }}%"></div></div>
                </li>
            @endforeach
        </ul>
    </x-ui.card>

    <x-ui.card title="Sign-ups and paying customers" subtitle="New sign-ups and customers who started paying, by month">
        <x-ui.chart type="bar" aria-label="Sign-ups and new paying customers by month" :labels="array_column($r['months'], 'label')"
                    :datasets="[['label' => 'Sign-ups', 'data' => array_column($r['months'], 'signups')], ['label' => 'New paying', 'data' => array_column($r['months'], 'new_paying')]]"
                    :empty="array_sum(array_column($r['months'], 'signups')) === 0" empty-title="No sign-ups in this period" />
    </x-ui.card>

    <x-ui.card title="By month" :padding="false">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-100 dark:divide-white/[0.06]" data-monthly-table>
                <thead><tr><th class="{{ $th }}">Month</th><th class="{{ $th }} text-right">Sign-ups</th><th class="{{ $th }} text-right">Activated</th><th class="{{ $th }} text-right">Converted</th><th class="{{ $th }} text-right">Paying (start → end)</th><th class="{{ $th }} text-right">Churned</th><th class="{{ $th }} text-right">Churn rate</th><th class="{{ $th }} text-right">Revenue</th><th class="{{ $th }} text-right">Discounts</th></tr></thead>
                <tbody class="divide-y divide-slate-100 dark:divide-white/[0.06]">
                    @foreach (array_reverse($r['months']) as $m)
                        <tr>
                            <td class="{{ $td }} whitespace-nowrap font-medium">{{ $m['label'] }}</td>
                            <td class="{{ $td }} text-right">{{ $m['signups'] }}</td>
                            <td class="{{ $td }} text-right">{{ $m['activated'] }}</td>
                            <td class="{{ $td }} text-right">{{ $m['converted'] }}</td>
                            <td class="{{ $td }} text-right">{{ $m['paying_start'] }} → {{ $m['paying_end'] }}</td>
                            <td class="{{ $td }} text-right">{{ $m['churned'] }}</td>
                            <td class="{{ $td }} text-right">{{ $m['churn_rate'] !== null ? $m['churn_rate'].'%' : '—' }}</td>
                            <td class="{{ $td }} text-right whitespace-nowrap">{{ $money($m['revenue']) }}</td>
                            <td class="{{ $td }} text-right whitespace-nowrap">{{ $money($m['discounts']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="px-4 py-3 text-xs text-slate-500 dark:text-slate-400">Activated = added a trading account; converted = paid at least once (both for that month's sign-ups). Paying = covered by a paid invoice period. Churned = paying at the start of the month but not at its end.</p>
    </x-ui.card>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <x-ui.card title="Coupons" data-coupon-stats>
            <dl class="space-y-2 text-sm">
                <div class="flex justify-between"><dt class="text-slate-500">Redeemed</dt><dd class="font-medium">{{ $r['coupons']['redeemed'] }}</dd></div>
                <div class="flex justify-between"><dt class="text-slate-500">Waiting for review</dt><dd class="font-medium">{{ $r['coupons']['pending'] }}</dd></div>
                <div class="flex justify-between"><dt class="text-slate-500">Discount given</dt><dd class="font-medium">{{ $money($r['coupons']['discount']) }}</dd></div>
            </dl>
        </x-ui.card>
        <x-ui.card title="Referrals" data-referral-stats>
            <dl class="space-y-2 text-sm">
                <div class="flex justify-between"><dt class="text-slate-500">Referred sign-ups</dt><dd class="font-medium">{{ $r['referrals']['signups'] }}</dd></div>
                <div class="flex justify-between"><dt class="text-slate-500">Referred paying</dt><dd class="font-medium">{{ $r['referrals']['paying'] }}</dd></div>
                <div class="flex justify-between"><dt class="text-slate-500">Revenue from referrals</dt><dd class="font-medium">{{ $money($r['referrals']['revenue']) }}</dd></div>
                @foreach (\App\Models\ReferralCommission::STATUSES as $k => $label)
                    @isset($r['referrals']['commissions'][$k])<div class="flex justify-between"><dt class="text-slate-500">Commission {{ strtolower($label) }}</dt><dd class="font-medium">{{ $money($r['referrals']['commissions'][$k]) }}</dd></div>@endisset
                @endforeach
            </dl>
        </x-ui.card>
        <x-ui.card title="Support" data-support-stats>
            <dl class="space-y-2 text-sm">
                <div class="flex justify-between"><dt class="text-slate-500">Tickets, last 30 days</dt><dd class="font-medium">{{ $r['support']['last_30_days'] }}</dd></div>
                <div class="flex justify-between"><dt class="text-slate-500">Median first response</dt><dd class="font-medium">{{ $r['support']['median_first_response_hours'] !== null ? $r['support']['median_first_response_hours'].' h' : '—' }}</dd></div>
                <div class="flex justify-between"><dt class="text-slate-500">Waiting for a reply</dt><dd class="font-medium">{{ $r['support']['open'] }}</dd></div>
            </dl>
        </x-ui.card>
    </div>

    <x-ui.card title="Most requested" subtitle="Open feedback by votes">
        @forelse ($r['feedback'] as $item)
            <div class="flex justify-between gap-3 py-1.5 text-sm"><span>{{ $item->title }}</span><span class="tabular-nums text-slate-500">{{ $item->votes_count }} {{ Str::plural('vote', $item->votes_count) }} · {{ $item->statusLabel() }}</span></div>
        @empty
            <p class="text-sm text-slate-500">No open feedback.</p>
        @endforelse
    </x-ui.card>
</div>
