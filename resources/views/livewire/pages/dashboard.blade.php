@php
    $cur = $report['currency'];
    $c = $report['charts'];
    $m = $report['metrics'];
    $money = ['tp' => ['format' => 'money', 'currency' => $cur]];
    $hasTrades = $m['total'] > 0;
    $polar = fn (array $g, string $label) => [[
        'label' => $label, 'data' => $g['values'], 'polarity' => true,
        'tpMeta' => ['trades' => $g['trades'], 'winRate' => $g['win_rate']],
    ]];
    $groupHeight = fn (array $g) => count($g['labels']) > 6 ? 'h-96' : 'h-64';
@endphp

<div class="space-y-6">
    <x-ui.page-header title="Dashboard" description="Performance calculated from your own closed trades. Every figure links back to journal records.">
        <x-slot:actions>
            <x-ui.button variant="secondary" :href="route('accounts.index')" wire:navigate icon="arrow-path">Sync & import</x-ui.button>
            <x-ui.button :href="route('journal.create')" wire:navigate icon="book-open">Add trade</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    @if ($accountCount === 0)
        <x-ui.alert type="info" title="Welcome to {{ config('tradepilot.name') }}">
            No trading accounts yet, so there is nothing to analyse. Add an account, then sync MT5, import a CSV or journal trades manually. Every figure is calculated from your own records.
        </x-ui.alert>
    @endif

    {{-- Filters: one row above all charts --}}
    <x-ui.card :padding="false">
        <div class="grid grid-cols-2 gap-3 p-4 sm:grid-cols-4 xl:grid-cols-8" data-dashboard-filters>
            <select wire:model.live="broker" aria-label="Broker" class="rounded-xl border-slate-300 text-sm dark:border-white/10 dark:bg-surface-850 dark:text-white">
                <option value="">All brokers</option>
                @foreach ($filterOptions['brokers'] as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach
            </select>
            <select wire:model.live="account" aria-label="Account" class="rounded-xl border-slate-300 text-sm dark:border-white/10 dark:bg-surface-850 dark:text-white">
                <option value="">All accounts</option>
                @foreach ($filterOptions['accounts'] as $a)<option value="{{ $a->public_id }}">{{ $a->name }}</option>@endforeach
            </select>
            <input type="date" wire:model.live="from" aria-label="From date" class="rounded-xl border-slate-300 text-sm dark:border-white/10 dark:bg-surface-850 dark:text-white">
            <input type="date" wire:model.live="to" aria-label="To date" class="rounded-xl border-slate-300 text-sm dark:border-white/10 dark:bg-surface-850 dark:text-white">
            <select wire:model.live="symbol" aria-label="Symbol" class="rounded-xl border-slate-300 text-sm dark:border-white/10 dark:bg-surface-850 dark:text-white">
                <option value="">All symbols</option>
                @foreach ($filterOptions['symbols'] as $s)<option value="{{ $s }}">{{ $s }}</option>@endforeach
            </select>
            <select wire:model.live="session" aria-label="Market session" class="rounded-xl border-slate-300 text-sm dark:border-white/10 dark:bg-surface-850 dark:text-white">
                <option value="">All sessions</option>
                @foreach ($filterOptions['sessions'] as $s)<option value="{{ $s->value }}">{{ $s->label() }}</option>@endforeach
            </select>
            <select wire:model.live="strategy" aria-label="Strategy" class="rounded-xl border-slate-300 text-sm dark:border-white/10 dark:bg-surface-850 dark:text-white">
                <option value="">All strategies</option>
                @foreach ($filterOptions['strategies'] as $s)<option value="{{ $s->public_id }}">{{ $s->name }}</option>@endforeach
            </select>
            <div class="flex items-center gap-2">
                @if (count($report['currencies']) > 1)
                    <select wire:model.live="currency" aria-label="Account currency" class="min-w-0 flex-1 rounded-xl border-slate-300 text-sm dark:border-white/10 dark:bg-surface-850 dark:text-white">
                        @foreach ($report['currencies'] as $code)<option value="{{ $code }}" @selected($code === $cur)>{{ $code }} accounts</option>@endforeach
                    </select>
                @endif
                <x-ui.button variant="ghost" size="sm" wire:click="clearFilters">Clear</x-ui.button>
            </div>
        </div>
        <p class="border-t border-slate-100 px-4 py-2 text-xs text-slate-500 dark:border-white/[0.06] dark:text-slate-400">
            Showing {{ $cur }} accounts. Dates use your time zone ({{ auth()->user()->timezone }}) and the trade close time. Trading equity = starting balance {{ \App\Support\Money::format($report['starting_balance'], $cur) }} + closed P&amp;L (deposits and withdrawals excluded).
        </p>
    </x-ui.card>

    {{-- KPI tiles --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4" data-kpis>
        @foreach ($stats as $stat)
            <x-ui.stat-card :label="$stat['label']" :value="$stat['value']" :icon="$stat['icon']" :hint="$stat['hint']" :empty="$stat['empty']" />
        @endforeach
    </div>

    @if (! $hasTrades)
        <x-ui.card>
            <x-ui.empty-state icon="chart-bar" title="No closed trades in this selection"
                              description="Charts appear once trades are synced from MT5, imported from CSV or added to the journal. Try clearing the filters." />
        </x-ui.card>
    @else
        <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
            <x-ui.card title="Equity curve" subtitle="Trading equity at the end of each day" class="xl:col-span-2">
                <x-ui.chart type="line" height="h-72" aria-label="Equity curve" :labels="$c['equity']['labels']"
                            :datasets="[['label' => 'Equity', 'data' => $c['equity']['values'], 'color' => 'brand']]" :options="$money" />
            </x-ui.card>
            <x-ui.card title="Drawdown" subtitle="Fall below the running equity peak">
                <x-ui.chart type="line" height="h-72" aria-label="Drawdown chart" :labels="$c['drawdown']['labels']"
                            :datasets="[['label' => 'Drawdown', 'data' => $c['drawdown']['values'], 'color' => 'drop', 'tension' => 0, 'fill' => 'origin']]"
                            :options="['tp' => ['format' => 'percent']]" />
            </x-ui.card>
        </div>

        <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
            <x-ui.card title="Daily P&L" subtitle="Net result per day" class="xl:col-span-2">
                <x-ui.chart type="bar" height="h-64" aria-label="Daily profit and loss" :labels="$c['daily']['labels']"
                            :datasets="[['label' => 'Net P&L', 'data' => $c['daily']['values'], 'polarity' => true]]" :options="$money" />
            </x-ui.card>
            <x-ui.card title="Monthly P&L" subtitle="Net result per month">
                <x-ui.chart type="bar" height="h-64" aria-label="Monthly profit and loss" :labels="$c['monthly']['labels']"
                            :datasets="[['label' => 'Net P&L', 'data' => $c['monthly']['values'], 'polarity' => true]]" :options="$money" />
            </x-ui.card>
        </div>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
            <x-ui.card title="Win rate" subtitle="Winning share of closed trades per month">
                <x-ui.chart type="bar" height="h-64" aria-label="Win rate by month" :labels="$c['win_rate']['labels']"
                            :datasets="[['label' => 'Win rate', 'data' => $c['win_rate']['values'], 'color' => 'brand', 'tpMeta' => ['trades' => $c['win_rate']['trades']]]]"
                            :options="['tp' => ['format' => 'percent'], 'scales' => ['y' => ['min' => 0, 'max' => 100]]]" />
            </x-ui.card>
            <x-ui.card title="Buy vs sell" subtitle="Net result by direction">
                <x-ui.chart type="bar" height="h-64" aria-label="Buy versus sell" :labels="$c['direction']['labels']" :datasets="$polar($c['direction'], 'Net P&L')" :options="$money" />
            </x-ui.card>
            <x-ui.card title="Trading session" subtitle="Net result by market session (open time, UTC)">
                <x-ui.chart type="bar" height="h-64" aria-label="Performance by trading session" :labels="$c['session']['labels']" :datasets="$polar($c['session'], 'Net P&L')" :options="$money" />
            </x-ui.card>
        </div>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            <x-ui.card title="Symbols" subtitle="Net result per instrument">
                <x-ui.chart type="bar" :height="$groupHeight($c['symbol'])" aria-label="Performance by symbol" :labels="$c['symbol']['labels']"
                            :datasets="$polar($c['symbol'], 'Net P&L')" :options="$money + ['indexAxis' => 'y']" />
            </x-ui.card>
            <x-ui.card title="Strategies" subtitle="Net result per strategy">
                <x-ui.chart type="bar" :height="$groupHeight($c['strategy'])" aria-label="Performance by strategy" :labels="$c['strategy']['labels']"
                            :datasets="$polar($c['strategy'], 'Net P&L')" :options="$money + ['indexAxis' => 'y']" />
            </x-ui.card>
        </div>
    @endif

    {{-- Broker comparison (Exness vs XM...) --}}
    @if (count($report['broker_comparison']) > 0)
        <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
            <x-ui.card title="Broker comparison" subtitle="Each broker on its own, with the other filters applied" class="xl:col-span-2" :padding="false">
                <div class="overflow-x-auto">
                    <table class="w-full text-sm" data-broker-comparison>
                        <thead class="text-left text-xs uppercase tracking-wide text-slate-500 dark:text-slate-400">
                            <tr class="border-b border-slate-100 dark:border-white/[0.06]">
                                <th class="px-3 py-3 font-medium sm:px-4">Metric</th>
                                @foreach ($report['broker_comparison'] as $row)<th class="px-3 py-3 text-right font-medium sm:px-4">{{ $row['broker'] }}</th>@endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 tabular dark:divide-white/[0.06]">
                            @foreach ([
                                'total' => ['Closed trades', fn ($v) => number_format($v)],
                                'win_rate' => ['Win rate', fn ($v) => $v === null ? '—' : $v.'%'],
                                'net_profit' => ['Net profit', fn ($v) => \App\Support\Money::format($v, $cur, signed: true)],
                                'gross_profit' => ['Gross profit', fn ($v) => \App\Support\Money::format($v, $cur)],
                                'gross_loss' => ['Gross loss', fn ($v) => \App\Support\Money::format($v, $cur)],
                                'profit_factor' => ['Profit factor', fn ($v) => $v ?? '—'],
                                'average_r' => ['Average R', fn ($v) => $v === null ? '—' : $v.'R'],
                                'average_win' => ['Average win', fn ($v) => $v === null ? '—' : \App\Support\Money::format($v, $cur)],
                                'average_loss' => ['Average loss', fn ($v) => $v === null ? '—' : \App\Support\Money::format($v, $cur)],
                                'max_drawdown' => ['Max drawdown', fn ($v) => \App\Support\Money::format($v, $cur)],
                                'max_drawdown_percent' => ['Max drawdown %', fn ($v) => $v.'%'],
                            ] as $key => [$label, $format])
                                <tr>
                                    <th scope="row" class="px-3 py-2.5 sm:px-4 text-left font-normal text-slate-600 dark:text-slate-300">{{ $label }}</th>
                                    @foreach ($report['broker_comparison'] as $row)
                                        <td class="px-3 py-2.5 text-right whitespace-nowrap sm:px-4 font-medium text-slate-900 dark:text-white">{{ $format($row[$key]) }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-ui.card>
            <x-ui.card title="Net P&L by broker" subtitle="Selected filters">
                @if ($hasTrades)
                    <x-ui.chart type="bar" height="h-64" aria-label="Performance by broker" :labels="$c['broker']['labels']" :datasets="$polar($c['broker'], 'Net P&L')" :options="$money" />
                @else
                    <x-ui.chart :empty="true" height="h-64" empty-title="No closed trades" />
                @endif
            </x-ui.card>
        </div>
    @endif

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <x-ui.card title="Recent trades" subtitle="Latest closed positions">
            @if ($recentTrades->isEmpty())
                <x-ui.empty-state icon="book-open" title="Your journal is empty"
                                  description="Trades from MT5 sync, CSV import or manual entry are listed here." />
            @else
                <ul class="divide-y divide-slate-100 dark:divide-white/[0.06]" data-recent-trades>
                    @foreach ($recentTrades as $trade)
                        <li class="flex items-center justify-between gap-3 py-2.5 first:pt-0 last:pb-0">
                            <a href="{{ route('journal.show', $trade) }}" wire:navigate class="min-w-0">
                                <span class="block text-sm font-medium text-slate-900 hover:underline dark:text-white">{{ $trade->symbol }} · {{ ucfirst($trade->direction->value) }} {{ rtrim(rtrim($trade->volume, '0'), '.') }}</span>
                                <span class="block truncate text-xs text-slate-500 dark:text-slate-400">{{ $trade->tradingAccount?->name }} · {{ $trade->closed_at->timezone(auth()->user()->timezone)->format('d M H:i') }}</span>
                            </a>
                            <x-ui.money :amount="$trade->net_profit" :currency="$trade->tradingAccount?->currency ?? 'USD'" signed />
                        </li>
                    @endforeach
                </ul>
            @endif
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
