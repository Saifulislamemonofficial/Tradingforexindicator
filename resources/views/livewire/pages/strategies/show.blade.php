@php
    $c = $report['charts'];
    $m = $report['metrics'];
    $money = ['tp' => ['format' => 'money', 'currency' => $cur]];
    $hasTrades = $m['total'] > 0;
    $polar = fn (array $g) => [[
        'label' => 'Net P&L', 'data' => $g['values'], 'polarity' => true,
        'tpMeta' => ['trades' => $g['trades'], 'winRate' => $g['win_rate']],
    ]];
@endphp

<div class="space-y-6">
    <x-ui.page-header :title="$strategy->name" :description="$strategy->description ?: 'Strategy performance from your closed trades.'">
        <x-slot:actions>
            <x-ui.button variant="secondary" :href="route('strategies.index')" wire:navigate>All strategies</x-ui.button>
            <x-ui.button variant="secondary" :href="route('journal.index', ['strategy' => $strategy->public_id])" wire:navigate icon="book-open">Trades</x-ui.button>
            <x-ui.button :href="route('strategies.edit', $strategy)" wire:navigate>Edit</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    @if (session('status'))
        <x-ui.alert type="success">{{ session('status') }}</x-ui.alert>
    @endif
    @unless ($strategy->is_active)
        <x-ui.alert type="info">This strategy is archived. Its statistics are kept, but it is hidden when journaling new trades.</x-ui.alert>
    @endunless

    @include('livewire.partials.period-filters')

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4" data-kpis>
        @foreach ($stats as $stat)
            <x-ui.stat-card :label="$stat['label']" :value="$stat['value']" :icon="$stat['icon']" :hint="$stat['hint']" :empty="$stat['empty']" />
        @endforeach
    </div>

    <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            @if ($hasTrades)
                <x-ui.card title="Equity curve" subtitle="Starting balance of the selected accounts plus this strategy's closed P&L">
                    <x-ui.chart type="line" height="h-72" aria-label="Strategy equity curve" :labels="$c['equity']['labels']"
                                :datasets="[['label' => 'Equity', 'data' => $c['equity']['values'], 'color' => 'brand']]" :options="$money" />
                </x-ui.card>
                <div class="grid grid-cols-1 gap-6 md:grid-cols-2">
                    <x-ui.card title="Monthly P&L">
                        <x-ui.chart type="bar" height="h-56" aria-label="Strategy monthly profit and loss" :labels="$c['monthly']['labels']"
                                    :datasets="[['label' => 'Net P&L', 'data' => $c['monthly']['values'], 'polarity' => true]]" :options="$money" />
                    </x-ui.card>
                    <x-ui.card title="Symbols">
                        <x-ui.chart type="bar" height="h-56" aria-label="Strategy profit by symbol" :labels="$c['symbol']['labels']" :datasets="$polar($c['symbol'])" :options="$money + ['indexAxis' => 'y']" />
                    </x-ui.card>
                    <x-ui.card title="Trading session" subtitle="Open time, UTC">
                        <x-ui.chart type="bar" height="h-56" aria-label="Strategy profit by session" :labels="$c['session']['labels']" :datasets="$polar($c['session'])" :options="$money" />
                    </x-ui.card>
                    <x-ui.card title="Buy vs sell">
                        <x-ui.chart type="bar" height="h-56" aria-label="Strategy buy versus sell" :labels="$c['direction']['labels']" :datasets="$polar($c['direction'])" :options="$money" />
                    </x-ui.card>
                </div>
            @else
                <x-ui.card>
                    <x-ui.empty-state icon="chart-bar" title="No closed trades with this strategy"
                                      description="Pick this strategy when journaling a trade (or on a synced trade's review page) and its results appear here." />
                </x-ui.card>
            @endif
        </div>

        <div class="space-y-6">
            <x-ui.card title="Rules" data-strategy-rules>
                <dl class="space-y-4 text-sm">
                    <div class="flex flex-wrap gap-1.5">
                        <x-ui.badge color="brand">{{ $strategy->timeframe ?: 'Any timeframe' }}</x-ui.badge>
                        @foreach ($strategy->symbols ?? [] as $symbol)<x-ui.badge>{{ $symbol }}</x-ui.badge>@endforeach
                    </div>
                    @foreach (['entry_rules' => 'Entry rules', 'exit_rules' => 'Exit rules', 'risk_rules' => 'Risk rules'] as $field => $label)
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-slate-500 dark:text-slate-400">{{ $label }}</dt>
                            <dd class="mt-1 whitespace-pre-line text-slate-700 dark:text-slate-300">{{ $strategy->{$field} ?: '—' }}</dd>
                        </div>
                    @endforeach
                </dl>
            </x-ui.card>

            <x-ui.card title="Latest trades">
                @if ($recentTrades->isEmpty())
                    <p class="text-sm text-slate-500 dark:text-slate-400">No closed trades yet.</p>
                @else
                    <ul class="divide-y divide-slate-100 dark:divide-white/[0.06]" data-recent-trades>
                        @foreach ($recentTrades as $trade)
                            <li class="flex items-center justify-between gap-3 py-2.5 first:pt-0 last:pb-0">
                                <a href="{{ route('journal.show', $trade) }}" wire:navigate class="min-w-0">
                                    <span class="block text-sm font-medium text-slate-900 hover:underline dark:text-white">{{ $trade->symbol }} · {{ ucfirst($trade->direction->value) }}</span>
                                    <span class="block truncate text-xs text-slate-500 dark:text-slate-400">{{ $trade->closed_at->timezone(auth()->user()->timezone)->format('d M Y H:i') }}{{ $trade->r_multiple !== null ? ' · '.$trade->r_multiple.'R' : '' }}</span>
                                </a>
                                <x-ui.money :amount="$trade->net_profit" :currency="$trade->tradingAccount?->currency ?? 'USD'" signed />
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.card>
        </div>
    </div>
</div>
