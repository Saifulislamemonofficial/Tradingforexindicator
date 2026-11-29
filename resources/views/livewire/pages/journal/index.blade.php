<div class="space-y-6">
    <x-ui.page-header title="Trade journal" description="Every trade from your accounts, with notes, screenshots and lessons.">
        <x-slot:actions>
            @if ($hasAccounts)
                <x-ui.button :href="route('journal.create')" wire:navigate icon="book-open">Add trade</x-ui.button>
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    @if (session('status'))
        <x-ui.alert type="success">{{ session('status') }}</x-ui.alert>
    @endif

    @unless ($hasAccounts)
        <x-ui.card>
            <x-ui.empty-state icon="wallet" title="Add a trading account first" description="Trades belong to a trading account. Add your Exness, XM or other broker account, then start journaling.">
                <x-ui.button :href="route('accounts.create')" wire:navigate size="sm">Add account</x-ui.button>
            </x-ui.empty-state>
        </x-ui.card>
    @else
        <x-ui.card :padding="false">
            <div class="grid grid-cols-2 gap-3 border-b border-slate-100 p-4 sm:grid-cols-3 lg:grid-cols-6 dark:border-white/[0.06]" data-filters>
                <div class="col-span-2 sm:col-span-3 lg:col-span-2">
                    <label for="search" class="sr-only">Search</label>
                    <input id="search" type="search" wire:model.live.debounce.300ms="search" placeholder="Search symbol, ticket, notes…"
                           class="block w-full rounded-xl border-slate-300 bg-white text-sm dark:border-white/10 dark:bg-white/5 dark:text-white">
                </div>
                @php($select = 'block w-full rounded-xl border-slate-300 bg-white text-sm dark:border-white/10 dark:bg-surface-850 dark:text-white')
                <select wire:model.live="account" class="{{ $select }}" aria-label="Account">
                    <option value="">All accounts</option>
                    @foreach ($accounts as $a)<option value="{{ $a->public_id }}">{{ $a->name }}</option>@endforeach
                </select>
                <select wire:model.live="broker" class="{{ $select }}" aria-label="Broker">
                    <option value="">All brokers</option>
                    @foreach ($brokers as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach
                </select>
                <select wire:model.live="assetClass" class="{{ $select }}" aria-label="Asset class">
                    <option value="">All assets</option>
                    @foreach ($assetClasses as $c)<option value="{{ $c->value }}">{{ $c->label() }}</option>@endforeach
                </select>
                <select wire:model.live="strategy" class="{{ $select }}" aria-label="Strategy">
                    <option value="">All strategies</option>
                    @foreach ($strategies as $s)<option value="{{ $s->public_id }}">{{ $s->name }}</option>@endforeach
                </select>
                <select wire:model.live="direction" class="{{ $select }}" aria-label="Direction">
                    <option value="">Buy &amp; sell</option><option value="buy">Buy</option><option value="sell">Sell</option>
                </select>
                <select wire:model.live="status" class="{{ $select }}" aria-label="Status">
                    <option value="">Open &amp; closed</option><option value="open">Open</option><option value="closed">Closed</option>
                </select>
                <select wire:model.live="result" class="{{ $select }}" aria-label="Result">
                    <option value="">Any result</option><option value="win">Winners</option><option value="loss">Losers</option><option value="breakeven">Breakeven</option>
                </select>
                <input type="date" wire:model.live="from" class="{{ $select }}" aria-label="From date">
                <input type="date" wire:model.live="to" class="{{ $select }}" aria-label="To date">
                <x-ui.button variant="ghost" size="sm" wire:click="clearFilters">Clear filters</x-ui.button>
            </div>

            @if ($trades->isEmpty())
                <x-ui.empty-state icon="book-open" title="No trades found" description="Try different filters, or add a trade manually." />
            @else
                {{-- Desktop table --}}
                <div class="hidden overflow-x-auto md:block">
                    <table class="min-w-full text-sm" data-trades-table>
                        <thead class="text-left text-xs uppercase tracking-wide text-slate-500 dark:text-slate-400">
                            <tr class="border-b border-slate-100 dark:border-white/[0.06]">
                                @foreach (['opened_at' => 'Opened', 'symbol' => 'Symbol'] as $col => $label)
                                    <th class="px-4 py-3 font-medium"><button wire:click="sortBy('{{ $col }}')" class="hover:text-slate-900 dark:hover:text-white">{{ $label }} @if ($sort === $col) {{ $dir === 'asc' ? '↑' : '↓' }}@endif</button></th>
                                @endforeach
                                <th class="px-4 py-3 font-medium">Side</th>
                                <th class="px-4 py-3 font-medium"><button wire:click="sortBy('volume')">Lots @if ($sort === 'volume') {{ $dir === 'asc' ? '↑' : '↓' }}@endif</button></th>
                                <th class="px-4 py-3 font-medium">Account</th>
                                <th class="px-4 py-3 font-medium">Strategy</th>
                                <th class="px-4 py-3 text-right font-medium"><button wire:click="sortBy('r_multiple')">R @if ($sort === 'r_multiple') {{ $dir === 'asc' ? '↑' : '↓' }}@endif</button></th>
                                <th class="px-4 py-3 text-right font-medium"><button wire:click="sortBy('net_profit')">Net P&amp;L @if ($sort === 'net_profit') {{ $dir === 'asc' ? '↑' : '↓' }}@endif</button></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-white/[0.06]">
                            @foreach ($trades as $trade)
                                <tr wire:key="t-{{ $trade->public_id }}" class="hover:bg-slate-50 dark:hover:bg-white/[0.02]">
                                    <td class="whitespace-nowrap px-4 py-3 text-slate-600 dark:text-slate-300">{{ $trade->opened_at->timezone(auth()->user()->timezone)->format('d M Y H:i') }}</td>
                                    <td class="px-4 py-3">
                                        <a href="{{ route('journal.show', $trade) }}" wire:navigate class="font-semibold text-slate-900 hover:text-brand-600 dark:text-white">{{ $trade->symbol }}</a>
                                        @if ($trade->screenshots_count)<span class="ml-1 text-xs text-slate-400" title="Screenshots">📎{{ $trade->screenshots_count }}</span>@endif
                                    </td>
                                    <td class="px-4 py-3"><x-ui.badge :color="$trade->direction->value === 'buy' ? 'profit' : 'loss'">{{ ucfirst($trade->direction->value) }}</x-ui.badge></td>
                                    <td class="tabular px-4 py-3">{{ rtrim(rtrim($trade->volume, '0'), '.') }}</td>
                                    <td class="px-4 py-3 text-slate-600 dark:text-slate-300">{{ $trade->tradingAccount?->name }} <span class="text-xs text-slate-400">{{ $trade->tradingAccount?->broker?->name }}</span></td>
                                    <td class="px-4 py-3 text-slate-600 dark:text-slate-300">{{ $trade->strategy?->name ?? '—' }}</td>
                                    <td class="tabular px-4 py-3 text-right">{{ $trade->r_multiple !== null ? $trade->r_multiple.'R' : '—' }}</td>
                                    <td class="px-4 py-3 text-right font-medium">
                                        @if ($trade->status->value === 'open')
                                            <x-ui.badge color="amber">Open</x-ui.badge>
                                        @else
                                            <x-ui.money :amount="$trade->net_profit" :currency="$trade->tradingAccount?->currency ?? 'USD'" signed />
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Mobile list --}}
                <ul class="divide-y divide-slate-100 md:hidden dark:divide-white/[0.06]">
                    @foreach ($trades as $trade)
                        <li wire:key="m-{{ $trade->public_id }}">
                            <a href="{{ route('journal.show', $trade) }}" wire:navigate class="flex items-center justify-between gap-3 px-4 py-3">
                                <div class="min-w-0">
                                    <p class="font-semibold">{{ $trade->symbol }} <span class="text-xs font-normal {{ $trade->direction->value === 'buy' ? 'text-emerald-600' : 'text-rose-600' }}">{{ ucfirst($trade->direction->value) }} {{ rtrim(rtrim($trade->volume, '0'), '.') }}</span></p>
                                    <p class="text-xs text-slate-500">{{ $trade->opened_at->timezone(auth()->user()->timezone)->format('d M H:i') }} · {{ $trade->tradingAccount?->name }}</p>
                                </div>
                                <div class="text-right text-sm font-medium">
                                    @if ($trade->status->value === 'open')
                                        <x-ui.badge color="amber">Open</x-ui.badge>
                                    @else
                                        <x-ui.money :amount="$trade->net_profit" :currency="$trade->tradingAccount?->currency ?? 'USD'" signed />
                                        @if ($trade->r_multiple !== null)<p class="text-xs text-slate-500">{{ $trade->r_multiple }}R</p>@endif
                                    @endif
                                </div>
                            </a>
                        </li>
                    @endforeach
                </ul>

                <div class="border-t border-slate-100 px-4 py-3 dark:border-white/[0.06]">{{ $trades->links() }}</div>
            @endif
        </x-ui.card>
    @endunless
</div>
