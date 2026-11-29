<div class="space-y-6">
    <x-ui.page-header title="Dashboard" description="Your trading performance across all connected accounts.">
        <x-slot:actions>
            <x-ui.button variant="secondary" icon="arrow-up-tray" disabled title="CSV import arrives in a later phase">Import CSV</x-ui.button>
            <x-ui.button icon="link" disabled title="Account connections arrive in a later phase">Connect account</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    @if ($accountCount === 0)
        <x-ui.alert type="info" title="Welcome to {{ config('tradepilot.name') }}">
            No trading accounts are connected yet, so there is nothing to analyse. Statistics appear here once trades are synced or imported. Every figure is calculated from your own records.
        </x-ui.alert>
    @else
        <x-ui.alert type="info" title="Your data is ready">
            You have {{ $accountCount }} {{ \Illuminate\Support\Str::plural('trading account', $accountCount) }} and {{ number_format($tradeCount) }} {{ \Illuminate\Support\Str::plural('trade', $tradeCount) }} stored. Performance analytics are calculated from these records in an upcoming phase.
        </x-ui.alert>
    @endif

    {{-- KPI row --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ($stats as $stat)
            <x-ui.stat-card :label="$stat['label']" :value="$stat['value']" :icon="$stat['icon']" :empty="$stat['empty']" />
        @endforeach
    </div>

    <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
        <x-ui.card title="Equity curve" subtitle="Balance and equity over time" class="xl:col-span-2">
            <x-ui.chart :empty="true" height="h-72"
                        empty-title="No equity history yet"
                        empty-description="Your equity curve is drawn from synced account snapshots." />
        </x-ui.card>

        <x-ui.card title="Performance by symbol" subtitle="Net result per instrument">
            <x-ui.chart type="doughnut" :empty="true" height="h-72"
                        empty-title="No closed trades yet"
                        empty-description="Breakdown by symbol (EURUSD, XAUUSD, BTCUSD…) appears after your first trades." />
        </x-ui.card>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <x-ui.card title="Recent trades" subtitle="Latest closed positions">
            <x-ui.empty-state icon="book-open" title="Your journal is empty"
                              description="Trades from MT5 sync or CSV import will be listed here with notes, tags and screenshots." />
        </x-ui.card>

        <x-ui.card title="Supported brokers" subtitle="Read-only connection methods">
            <ul class="divide-y divide-slate-100 dark:divide-white/[0.06]" data-brokers>
                @foreach ($brokers as $broker)
                    <li class="flex flex-col gap-2 py-3 first:pt-0 last:pb-0 sm:flex-row sm:items-center sm:justify-between">
                        <span class="text-sm font-medium text-slate-800 dark:text-slate-100">{{ $broker['name'] }}</span>
                        <span class="flex flex-wrap gap-1.5">
                            @foreach ($broker['connectors'] as $connector)
                                <x-ui.badge :color="$connector['key'] === 'csv' ? 'slate' : 'brand'">
                                    {{ $connector['label'] }}@if ($connector['optional']) <span class="opacity-70">(optional)</span>@endif
                                </x-ui.badge>
                            @endforeach
                        </span>
                    </li>
                @endforeach
            </ul>
            <x-slot:footer>
                <p class="flex items-center gap-2 text-xs text-slate-500 dark:text-slate-400">
                    <x-ui.icon name="lock-closed" class="size-4" />
                    Broker trading passwords are never stored. Integrations cannot open or close trades.
                </p>
            </x-slot:footer>
        </x-ui.card>
    </div>
</div>
