@php
    $select = 'rounded-xl border-slate-300 text-sm dark:border-white/10 dark:bg-surface-850 dark:text-white';
    $first = array_key_first($monthly['series']);
@endphp

<div class="space-y-6">
    <x-ui.page-header title="Revenue" description="Only verified payments count. Each currency is totalled separately.">
        <x-slot:actions>
            <x-ui.button variant="secondary" icon="document-chart-bar" :href="route('admin.revenue.export', array_filter(['from' => $from, 'to' => $to]))" data-export-invoices>Export CSV</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <x-ui.card :padding="false">
        <div class="flex flex-wrap items-center gap-3 p-4 text-sm">
            <input type="date" wire:model.live="from" aria-label="From date" class="{{ $select }}">
            <span class="text-slate-400">to</span>
            <input type="date" wire:model.live="to" aria-label="To date" class="{{ $select }}">
            <span class="text-xs text-slate-500 dark:text-slate-400">{{ $start->format('d M Y') }} – {{ $end->format('d M Y') }} ({{ $tz }})</span>
        </div>
    </x-ui.card>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3" data-revenue-totals>
        @forelse ($totals as $currency => $t)
            <x-ui.stat-card :label="'Revenue '.$currency" :value="\App\Support\Money::format($t['amount'], $currency)" icon="banknotes" :hint="$t['count'].' '.str('payment')->plural($t['count']).' · MRR '.\App\Support\Money::format($mrr[$currency] ?? '0', $currency)" />
        @empty
            <x-ui.stat-card label="Revenue" :value="null" icon="banknotes" empty="No verified payments in this period" />
        @endforelse
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <x-ui.card title="Revenue by month" subtitle="Last 12 months" class="lg:col-span-2">
            <x-ui.chart type="bar" aria-label="Revenue by month" :labels="$monthly['labels']"
                        :datasets="collect($monthly['series'])->map(fn ($data, $cur) => ['label' => $cur, 'data' => $data])->values()->all()"
                        :options="['tp' => ['format' => 'money', 'currency' => $first ?? 'USD']]"
                        :empty="$monthly['series'] === []" empty-title="No revenue yet" />
        </x-ui.card>
        <x-ui.card title="By plan" subtitle="Selected period">
            @forelse ($byPlan as $currency => $plans)
                <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $currency }}</p>
                <dl class="mb-4 space-y-1.5 text-sm">
                    @foreach ($plans as $plan => $amount)
                        <div class="flex justify-between"><dt>{{ ucfirst($plan) }}</dt><dd class="font-medium"><x-ui.money :amount="$amount" :currency="$currency" /></dd></div>
                    @endforeach
                </dl>
            @empty
                <p class="text-sm text-slate-500 dark:text-slate-400">No revenue in this period.</p>
            @endforelse
        </x-ui.card>
    </div>

    <x-ui.card title="Invoices" :padding="false" data-invoice-list>
        @if ($invoices->isEmpty())
            <div class="p-5"><x-ui.empty-state icon="document-chart-bar" title="No invoices in this period" /></div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="text-left text-xs uppercase tracking-wide text-slate-500 dark:text-slate-400">
                        <tr class="border-b border-slate-100 dark:border-white/[0.06]"><th class="px-5 py-2 font-medium">Invoice</th><th class="px-5 py-2 font-medium">Customer</th><th class="hidden px-5 py-2 font-medium md:table-cell">Description</th><th class="px-5 py-2 font-medium">Paid</th><th class="px-5 py-2 text-right font-medium">Total</th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-white/[0.06]">
                        @foreach ($invoices as $inv)
                            <tr>
                                <td class="px-5 py-3"><a href="{{ route('billing.invoice', $inv) }}" target="_blank" rel="noopener" class="font-medium text-brand-600 dark:text-brand-300">{{ $inv->number }}</a></td>
                                <td class="px-5 py-3"><a href="{{ route('admin.users.show', $inv->user_id) }}" wire:navigate class="hover:text-brand-600">{{ $inv->user?->name }}</a></td>
                                <td class="hidden px-5 py-3 text-slate-600 md:table-cell dark:text-slate-300">{{ $inv->description }}</td>
                                <td class="whitespace-nowrap px-5 py-3 text-slate-600 dark:text-slate-300">{{ $inv->paid_at?->timezone($tz)->format('d M Y') }}</td>
                                <td class="px-5 py-3 text-right"><x-ui.money :amount="$inv->total" :currency="$inv->currency" /></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="px-5 py-3">{{ $invoices->links() }}</div>
        @endif
    </x-ui.card>
</div>
