@php
    $select = 'rounded-xl border-slate-300 text-sm dark:border-white/10 dark:bg-surface-850 dark:text-white';
    $tz = auth()->user()->timezone;
@endphp

<div class="space-y-6">
    <x-ui.page-header title="Screenshots" description="Every chart screenshot from your journal. Add captions, label them before, during or after the trade, and remove the ones you no longer need.">
        <x-slot:actions>
            <span class="text-xs text-slate-500 dark:text-slate-400" data-storage>{{ number_format($totalCount) }} {{ str('screenshot')->plural($totalCount) }} · {{ \Illuminate\Support\Number::fileSize($totalBytes, 1) }}</span>
        </x-slot:actions>
    </x-ui.page-header>

    @if (session('status'))
        <x-ui.alert type="success">{{ session('status') }}</x-ui.alert>
    @endif

    <x-ui.card :padding="false">
        <div class="grid grid-cols-2 gap-3 p-4 sm:grid-cols-3 lg:grid-cols-6" data-screenshot-filters>
            <select wire:model.live="account" aria-label="Account" class="col-span-2 sm:col-span-1 {{ $select }}">
                <option value="">All accounts</option>
                @foreach ($accounts as $a)<option value="{{ $a->public_id }}">{{ $a->name }}</option>@endforeach
            </select>
            <select wire:model.live="symbol" aria-label="Symbol" class="{{ $select }}">
                <option value="">All symbols</option>
                @foreach ($symbols as $s)<option value="{{ $s }}">{{ $s }}</option>@endforeach
            </select>
            <select wire:model.live="type" aria-label="Taken" class="{{ $select }}">
                <option value="">Before, during, after</option>
                @foreach ($types as $t)<option value="{{ $t->value }}">{{ $t->label() }}</option>@endforeach
            </select>
            <input type="date" wire:model.live="from" aria-label="Trades opened from" class="{{ $select }}">
            <input type="date" wire:model.live="to" aria-label="Trades opened until" class="{{ $select }}">
            <div class="flex items-center"><x-ui.button variant="ghost" size="sm" wire:click="clearFilters">Clear</x-ui.button></div>
        </div>
    </x-ui.card>

    @if ($shots->isEmpty())
        <x-ui.card>
            <x-ui.empty-state icon="photo" title="{{ $totalCount ? 'No screenshots match these filters' : 'No screenshots yet' }}"
                              description="Add screenshots from a trade's page in the journal. They are stored privately and only you can see them." />
        </x-ui.card>
    @else
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4" data-screenshot-grid>
            @foreach ($shots as $shot)
                @php($trade = $shot->trade)
                <figure wire:key="shot-{{ $shot->public_id }}" class="overflow-hidden rounded-2xl border border-slate-200/80 bg-white dark:border-white/[0.06] dark:bg-surface-900">
                    <a href="{{ route('screenshots.show', $shot) }}" target="_blank" rel="noopener" class="block bg-slate-100 dark:bg-white/5">
                        <img src="{{ route('screenshots.show', $shot) }}" alt="{{ $shot->caption ?? $trade->symbol.' screenshot' }}" class="aspect-video w-full object-cover" loading="lazy">
                    </a>
                    <figcaption class="space-y-2.5 p-3">
                        <div class="flex items-start justify-between gap-2">
                            <a href="{{ route('journal.show', $trade) }}" wire:navigate class="min-w-0 text-sm">
                                <span class="block font-medium text-slate-900 hover:underline dark:text-white">{{ $trade->symbol }} · {{ ucfirst($trade->direction->value) }}</span>
                                <span class="block truncate text-xs text-slate-500 dark:text-slate-400">{{ $trade->opened_at->timezone($tz)->format('d M Y H:i') }} · {{ $trade->tradingAccount?->name }}</span>
                            </a>
                            @if ($trade->status->value === 'closed')
                                <x-ui.money :amount="$trade->net_profit" :currency="$trade->tradingAccount?->currency ?? 'USD'" signed class="text-sm" />
                            @endif
                        </div>
                        <div class="flex gap-2">
                            <select aria-label="When was it taken" wire:change="updateType('{{ $shot->public_id }}', $event.target.value)" class="w-28 shrink-0 rounded-lg border-slate-300 py-1 text-xs dark:border-white/10 dark:bg-surface-850 dark:text-white">
                                @foreach ($types as $t)<option value="{{ $t->value }}" @selected($shot->type === $t)>{{ $t->label() }}</option>@endforeach
                            </select>
                            <input type="text" value="{{ $shot->caption }}" maxlength="255" placeholder="Add a caption" aria-label="Caption"
                                   wire:change="updateCaption('{{ $shot->public_id }}', $event.target.value)"
                                   class="min-w-0 flex-1 rounded-lg border-slate-300 py-1 text-xs dark:border-white/10 dark:bg-white/5 dark:text-white">
                        </div>
                        <div class="flex items-center justify-between text-xs text-slate-500 dark:text-slate-400">
                            <span>{{ \Illuminate\Support\Number::fileSize($shot->size_bytes ?? 0, 1) }}</span>
                            <span class="flex gap-3">
                                <a href="{{ route('screenshots.show', ['screenshot' => $shot, 'download' => 1]) }}" class="font-medium text-brand-600 hover:underline dark:text-brand-300">Download</a>
                                <button type="button" wire:click="delete('{{ $shot->public_id }}')" wire:confirm="Delete this screenshot? This cannot be undone." class="font-medium text-loss-600 hover:underline dark:text-loss-500">Delete</button>
                            </span>
                        </div>
                    </figcaption>
                </figure>
            @endforeach
        </div>
        <div>{{ $shots->links() }}</div>
    @endif
</div>
