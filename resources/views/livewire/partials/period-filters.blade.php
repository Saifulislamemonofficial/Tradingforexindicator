{{-- Account / date range / currency filters for WithPeriodFilters pages. Needs $accounts, $currencies, $cur. --}}
<x-ui.card :padding="false">
    <div class="grid grid-cols-2 gap-3 p-4 sm:grid-cols-4 lg:grid-cols-5" data-period-filters>
        <select wire:model.live="account" aria-label="Account" class="col-span-2 rounded-xl border-slate-300 text-sm sm:col-span-1 dark:border-white/10 dark:bg-surface-850 dark:text-white">
            <option value="">All accounts</option>
            @foreach ($accounts as $a)<option value="{{ $a->public_id }}">{{ $a->name }} ({{ $a->currency }})</option>@endforeach
        </select>
        <input type="date" wire:model.live="from" aria-label="From date" class="rounded-xl border-slate-300 text-sm dark:border-white/10 dark:bg-surface-850 dark:text-white">
        <input type="date" wire:model.live="to" aria-label="To date" class="rounded-xl border-slate-300 text-sm dark:border-white/10 dark:bg-surface-850 dark:text-white">
        @if (count($currencies) > 1)
            <select wire:model.live="currency" aria-label="Account currency" class="rounded-xl border-slate-300 text-sm dark:border-white/10 dark:bg-surface-850 dark:text-white">
                @foreach ($currencies as $code)<option value="{{ $code }}" @selected($code === $cur)>{{ $code }} accounts</option>@endforeach
            </select>
        @endif
        <div class="flex items-center"><x-ui.button variant="ghost" size="sm" wire:click="clearFilters">Clear</x-ui.button></div>
    </div>
    <p class="border-t border-slate-100 px-4 py-2 text-xs text-slate-500 dark:border-white/[0.06] dark:text-slate-400">
        Closed trades on {{ $cur }} accounts. Dates use your time zone ({{ auth()->user()->timezone }}) and the trade close time.
    </p>
</x-ui.card>
