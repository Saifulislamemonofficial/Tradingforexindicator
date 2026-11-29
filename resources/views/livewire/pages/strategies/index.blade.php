@php
    use App\Support\Money;
    $rows = $summary['rows'];
    $withTrades = array_values(array_filter($rows, fn ($r) => $r['total'] > 0));
    usort($withTrades, fn ($a, $b) => \Brick\Math\BigDecimal::of($b['net_profit'])->compareTo($a['net_profit']));
@endphp

<div class="space-y-6">
    <x-ui.page-header title="Strategies" description="Your playbook, with each strategy's results calculated from your closed trades.">
        <x-slot:actions>
            <x-ui.button :href="route('strategies.create')" wire:navigate icon="light-bulb">New strategy</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    @if (session('status'))
        <x-ui.alert type="success">{{ session('status') }}</x-ui.alert>
    @endif

    @include('livewire.partials.period-filters')

    @if (count($withTrades) > 0)
        <x-ui.card title="Net P&L by strategy" :subtitle="$summary['total'].' closed trades in this selection'">
            <x-ui.chart type="bar" :height="count($withTrades) > 6 ? 'h-96' : 'h-64'" aria-label="Net profit by strategy"
                        :labels="array_column($withTrades, 'name')"
                        :datasets="[['label' => 'Net P&L', 'data' => array_column($withTrades, 'net_profit'), 'polarity' => true, 'tpMeta' => ['trades' => array_column($withTrades, 'total'), 'winRate' => array_column($withTrades, 'win_rate')]]]"
                        :options="['tp' => ['format' => 'money', 'currency' => $cur], 'indexAxis' => 'y']" />
        </x-ui.card>
    @endif

    @if ($rows === [])
        <x-ui.card>
            <x-ui.empty-state icon="light-bulb" title="No strategies yet"
                              description="Write down the setups you trade, then pick one when journaling a trade to see which strategy really works.">
                <x-ui.button :href="route('strategies.create')" wire:navigate>Create your first strategy</x-ui.button>
            </x-ui.empty-state>
        </x-ui.card>
    @else
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2 2xl:grid-cols-3" data-strategy-list>
            @foreach ($rows as $row)
                @php($s = $row['strategy'])
                <x-ui.card wire:key="strategy-{{ $s?->public_id ?? 'none' }}" data-strategy="{{ $row['name'] }}">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            @if ($s && ! $s->trashed())
                                <a href="{{ route('strategies.show', $s) }}" wire:navigate class="block truncate text-base font-semibold text-slate-900 hover:underline dark:text-white">{{ $row['name'] }}</a>
                            @else
                                <p class="truncate text-base font-semibold text-slate-900 dark:text-white">{{ $row['name'] }}</p>
                            @endif
                            <p class="mt-0.5 truncate text-xs text-slate-500 dark:text-slate-400">
                                @if ($s)
                                    {{ collect([$s->timeframe, implode(', ', array_slice($s->symbols ?? [], 0, 4))])->filter()->implode(' · ') ?: 'No timeframe or symbols set' }}
                                @else
                                    Trades journaled without a strategy
                                @endif
                            </p>
                        </div>
                        @if ($s?->trashed())
                            <x-ui.badge color="loss">Deleted</x-ui.badge>
                        @elseif ($s && ! $s->is_active)
                            <x-ui.badge>Archived</x-ui.badge>
                        @elseif ($s)
                            <x-ui.badge color="brand">Active</x-ui.badge>
                        @endif
                    </div>

                    <dl class="mt-4 grid grid-cols-3 gap-x-3 gap-y-3 text-sm" data-strategy-metrics>
                        <div><dt class="text-xs text-slate-500 dark:text-slate-400">Trades</dt><dd class="tabular mt-0.5 font-semibold">{{ $row['total'] }}</dd></div>
                        <div><dt class="text-xs text-slate-500 dark:text-slate-400">Win rate</dt><dd class="tabular mt-0.5 font-semibold">{{ $row['win_rate'] !== null ? $row['win_rate'].'%' : '—' }}</dd></div>
                        <div><dt class="text-xs text-slate-500 dark:text-slate-400">Profit factor</dt><dd class="tabular mt-0.5 font-semibold" title="{{ $row['total'] && $row['profit_factor'] === null ? 'No losing trades' : '' }}">{{ $row['profit_factor'] ?? '—' }}</dd></div>
                        <div class="col-span-2"><dt class="text-xs text-slate-500 dark:text-slate-400">Net P&amp;L</dt><dd class="mt-0.5 font-semibold">@if ($row['total'])<x-ui.money :amount="$row['net_profit']" :currency="$cur" signed />@else<span class="text-slate-400">—</span>@endif</dd></div>
                        <div><dt class="text-xs text-slate-500 dark:text-slate-400">Average R</dt><dd class="tabular mt-0.5 font-semibold">{{ $row['average_r'] !== null ? $row['average_r'].'R' : '—' }}</dd></div>
                    </dl>

                    @if ($s && ! $s->trashed())
                        <div class="mt-4 flex flex-wrap gap-2 border-t border-slate-100 pt-4 dark:border-white/[0.06]">
                            <x-ui.button size="sm" variant="secondary" :href="route('strategies.show', $s)" wire:navigate>Details</x-ui.button>
                            <x-ui.button size="sm" variant="secondary" :href="route('strategies.edit', $s)" wire:navigate>Edit</x-ui.button>
                            <x-ui.button size="sm" variant="ghost" wire:click="toggleActive('{{ $s->public_id }}')">{{ $s->is_active ? 'Archive' : 'Activate' }}</x-ui.button>
                            <x-ui.button size="sm" variant="ghost" class="text-loss-600 dark:text-loss-500" wire:click="delete('{{ $s->public_id }}')"
                                         wire:confirm="Delete {{ $s->name }}? Its trades keep the strategy for past statistics and you can restore it later.">Delete</x-ui.button>
                        </div>
                    @elseif (! $s)
                        <div class="mt-4 border-t border-slate-100 pt-4 dark:border-white/[0.06]">
                            <a href="{{ route('journal.index') }}" wire:navigate class="text-xs font-medium text-brand-600 hover:underline dark:text-brand-300">Assign strategies in the journal →</a>
                        </div>
                    @endif
                </x-ui.card>
            @endforeach
        </div>
    @endif

    @if ($deleted->isNotEmpty())
        <x-ui.card title="Deleted strategies" subtitle="Their trades still count under the strategy name. Restore one to use it again." data-deleted-strategies>
            <ul class="divide-y divide-slate-100 dark:divide-white/[0.06]">
                @foreach ($deleted as $d)
                    <li wire:key="deleted-{{ $d->public_id }}" class="flex items-center justify-between gap-3 py-2.5 first:pt-0 last:pb-0">
                        <span class="min-w-0 text-sm"><span class="font-medium text-slate-800 dark:text-slate-100">{{ $d->name }}</span> <span class="text-xs text-slate-500 dark:text-slate-400">· {{ $d->trades_count }} {{ str('trade')->plural($d->trades_count) }}</span></span>
                        <x-ui.button size="sm" variant="secondary" wire:click="restore('{{ $d->public_id }}')">Restore</x-ui.button>
                    </li>
                @endforeach
            </ul>
        </x-ui.card>
    @endif
</div>
