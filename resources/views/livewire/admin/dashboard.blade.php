@php
    $fmtMulti = fn (array $byCurrency) => $byCurrency === [] ? null : collect($byCurrency)->map(fn ($v, $c) => \App\Support\Money::format(is_array($v) ? $v['amount'] : $v, $c))->implode(' · ');
@endphp

<div class="space-y-6">
    <x-ui.page-header title="Admin overview" description="Platform figures from real records. Money is shown per currency; complimentary plans are not revenue.">
        <x-slot:actions>
            <x-ui.button :href="route('admin.payments.index')" wire:navigate icon="banknotes">Review payments @if ($pending['count'])({{ $pending['count'] }})@endif</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    @if ($pending['count'])
        <x-ui.alert type="warning" title="{{ $pending['count'] }} {{ str('payment')->plural($pending['count']) }} waiting for verification">
            Customers are waiting: {{ $fmtMulti($pending['amounts']) }}. Check each transaction in your bKash/Nagad/bank statement before approving.
        </x-ui.alert>
    @endif

    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4" data-admin-kpis>
        <x-ui.stat-card label="Users" :value="number_format($users['total'])" icon="users" :hint="$users['new_30d'].' new in 30 days'" />
        <x-ui.stat-card label="Paying customers" :value="number_format($paying)" icon="credit-card" :hint="$expiring.' plan(s) end within 7 days'" />
        <x-ui.stat-card label="MRR" :value="$fmtMulti($mrr)" icon="chart-bar" hint="Running paid plans, yearly ÷ 12" empty="No paid plans yet" />
        <x-ui.stat-card label="Revenue this month" :value="$fmtMulti($thisMonth)" icon="banknotes" :hint="'Last month: '.($fmtMulti($lastMonth) ?? '—')" empty="No payments this month" />
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <x-ui.card title="Revenue by month" subtitle="Verified payments, last 12 months ({{ $tz }})" class="lg:col-span-2">
            @php $first = array_key_first($monthly['series']); @endphp
            <x-ui.chart type="bar" aria-label="Revenue by month" :labels="$monthly['labels']"
                        :datasets="collect($monthly['series'])->map(fn ($data, $cur) => ['label' => $cur, 'data' => $data])->values()->all()"
                        :options="['tp' => ['format' => 'money', 'currency' => $first ?? 'USD']]"
                        :empty="$monthly['series'] === []" empty-title="No revenue yet" empty-description="Approved payments will appear here." />
        </x-ui.card>
        <x-ui.card title="Users by plan" subtitle="Current plan of every user" data-plan-distribution>
            <ul class="space-y-3">
                @foreach ($plans as $slug => $count)
                    @php $pct = $users['total'] ? round($count / $users['total'] * 100) : 0; @endphp
                    <li>
                        <div class="flex justify-between text-sm"><span class="font-medium">{{ \App\Models\Plan::forSlug($slug)?->name ?? ucfirst($slug) }}</span><span class="tabular text-slate-500 dark:text-slate-400">{{ $count }} · {{ $pct }}%</span></div>
                        <div class="mt-1 h-2 overflow-hidden rounded-full bg-slate-100 dark:bg-white/10"><div class="h-full rounded-full bg-brand-500" style="width: {{ $pct }}%"></div></div>
                    </li>
                @endforeach
            </ul>
            <p class="mt-4 text-xs text-slate-500 dark:text-slate-400">{{ $users['suspended'] }} suspended · {{ $users['admins'] }} {{ str('admin')->plural($users['admins']) }}</p>
        </x-ui.card>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <x-ui.card title="Latest payments" :padding="false">
            @forelse ($recentPayments as $p)
                <a href="{{ route('admin.payments.index', ['status' => $p->status->value]) }}" wire:navigate class="flex items-center justify-between gap-3 border-b border-slate-100 px-5 py-3 text-sm last:border-0 hover:bg-slate-50 dark:border-white/[0.06] dark:hover:bg-white/[0.03]">
                    <div class="min-w-0">
                        <p class="truncate font-medium">{{ $p->user?->name }}</p>
                        <p class="truncate text-xs text-slate-500 dark:text-slate-400">{{ ucfirst($p->plan->value) }} · {{ $p->methodLabel() }} · {{ $p->created_at->timezone($tz)->format('d M H:i') }}</p>
                    </div>
                    <div class="flex shrink-0 items-center gap-2"><x-ui.money :amount="$p->amount" :currency="$p->currency" /><x-ui.badge :color="$p->status->badge()">{{ ucfirst($p->status->value) }}</x-ui.badge></div>
                </a>
            @empty
                <div class="p-5"><x-ui.empty-state icon="banknotes" title="No payments yet" /></div>
            @endforelse
        </x-ui.card>
        <x-ui.card title="New users" :padding="false">
            @foreach ($recentUsers as $u)
                <a href="{{ route('admin.users.show', $u) }}" wire:navigate class="flex items-center justify-between gap-3 border-b border-slate-100 px-5 py-3 text-sm last:border-0 hover:bg-slate-50 dark:border-white/[0.06] dark:hover:bg-white/[0.03]">
                    <div class="min-w-0"><p class="truncate font-medium">{{ $u->name }}</p><p class="truncate text-xs text-slate-500 dark:text-slate-400">{{ $u->email }}</p></div>
                    <span class="shrink-0 text-xs text-slate-500 dark:text-slate-400">{{ $u->created_at->timezone($tz)->format('d M Y') }}</span>
                </a>
            @endforeach
        </x-ui.card>
    </div>
</div>
