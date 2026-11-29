@php
    $m = $report['metrics'];
    $select = 'rounded-xl border-slate-300 text-sm dark:border-white/10 dark:bg-surface-850 dark:text-white';
@endphp

<div class="space-y-6">
    <x-ui.page-header title="Reports" description="Download your trades and performance reports. Every figure comes from your own trade records, the same as on the dashboard.">
        <x-slot:actions>
            <x-ui.button variant="secondary" :href="route('imports.create')" wire:navigate icon="arrow-up-tray">Import trades</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <x-ui.card :padding="false">
        <div class="grid grid-cols-2 gap-3 p-4 sm:grid-cols-3 xl:grid-cols-7" data-report-filters>
            <select wire:model.live="account" aria-label="Account" class="col-span-2 sm:col-span-1 {{ $select }}">
                <option value="">All accounts</option>
                @foreach ($accounts as $a)<option value="{{ $a->public_id }}">{{ $a->name }} ({{ $a->currency }})</option>@endforeach
            </select>
            <input type="date" wire:model.live="from" aria-label="From date" class="{{ $select }}">
            <input type="date" wire:model.live="to" aria-label="To date" class="{{ $select }}">
            <select wire:model.live="symbol" aria-label="Symbol" class="{{ $select }}">
                <option value="">All symbols</option>
                @foreach ($symbols as $s)<option value="{{ $s }}">{{ $s }}</option>@endforeach
            </select>
            <select wire:model.live="strategy" aria-label="Strategy" class="{{ $select }}">
                <option value="">All strategies</option>
                @foreach ($strategies as $s)<option value="{{ $s->public_id }}">{{ $s->name }}{{ $s->trashed() ? ' (deleted)' : '' }}</option>@endforeach
            </select>
            @if (count($currencies) > 1)
                <select wire:model.live="currency" aria-label="Account currency" class="{{ $select }}">
                    @foreach ($currencies as $code)<option value="{{ $code }}" @selected($code === $cur)>{{ $code }} accounts</option>@endforeach
                </select>
            @endif
            <div class="flex items-center"><x-ui.button variant="ghost" size="sm" wire:click="clearFilters">Clear</x-ui.button></div>
        </div>
        <p class="border-t border-slate-100 px-4 py-2 text-xs text-slate-500 dark:border-white/[0.06] dark:text-slate-400">
            Dates use your time zone ({{ auth()->user()->timezone }}) and the trade close time. Performance reports cover closed trades on {{ $cur }} accounts.
        </p>
    </x-ui.card>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3" data-exports>
        <x-ui.card title="Trades (CSV)" subtitle="Every trade with prices, costs, R-multiple, strategy and psychology notes.">
            <p class="text-sm text-slate-600 dark:text-slate-300"><span class="tabular text-2xl font-semibold text-slate-900 dark:text-white">{{ number_format($csvCount) }}</span> {{ str('trade')->plural($csvCount) }}{{ count($currencies) > 1 && $currency === '' ? ' in all currencies' : '' }}</p>
            <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">Opens in Excel, Google Sheets and Numbers. The file can be imported again with the import wizard.</p>
            <x-slot:footer>
                <x-ui.button :href="route('reports.trades-csv', $csvQuery)" icon="document-chart-bar" class="w-full" data-export="csv">Download CSV</x-ui.button>
            </x-slot:footer>
        </x-ui.card>

        <x-ui.card title="Excel report (.xlsx)" subtitle="Summary, trades, monthly results, strategies, breakdowns and psychology on separate sheets.">
            <p class="text-sm text-slate-600 dark:text-slate-300"><span class="tabular text-2xl font-semibold text-slate-900 dark:text-white">{{ number_format($m['total']) }}</span> closed {{ str('trade')->plural($m['total']) }} · {{ $cur }}</p>
            <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">Numbers are real numeric cells, ready for your own formulas and charts.</p>
            <x-slot:footer>
                <x-ui.button :href="route('reports.xlsx', $query)" icon="document-chart-bar" class="w-full" data-export="xlsx">Download Excel</x-ui.button>
            </x-slot:footer>
        </x-ui.card>

        <x-ui.card title="PDF performance report" subtitle="A4 report with key figures, equity curve, monthly results, strategies, symbols, psychology, best and worst trades.">
            <p class="text-sm text-slate-600 dark:text-slate-300">Net profit <x-ui.money :amount="$m['total'] ? $m['net_profit'] : null" :currency="$cur" signed class="font-semibold" /></p>
            <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">For printing or sharing with a mentor. Contains no account numbers or passwords.</p>
            <x-slot:footer>
                <x-ui.button :href="route('reports.pdf', $query)" icon="document-chart-bar" class="w-full" data-export="pdf">Download PDF</x-ui.button>
            </x-slot:footer>
        </x-ui.card>
    </div>
</div>
