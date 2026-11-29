@php($tz = auth()->user()->timezone)
@php($cur = $trade->tradingAccount?->currency ?? 'USD')
@php($num = fn ($v) => $v === null ? '—' : (str_contains($v, '.') ? rtrim(rtrim($v, '0'), '.') : $v))
<div class="space-y-6">
    <x-ui.page-header :title="'Review '.$trade->symbol.' '.ucfirst($trade->direction->value)"
                      description="Strategy, psychology and lessons. Execution data stays exactly as recorded.">
        <x-slot:actions>
            <x-ui.button variant="secondary" :href="route('journal.show', $trade)" wire:navigate>Cancel</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <form wire:submit="save" class="grid grid-cols-1 gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            @include('livewire.pages.journal.partials.journal-fields')
        </div>

        <div class="space-y-6">
            <x-ui.card title="Trade" :subtitle="$trade->source->value === 'manual' ? 'Manual entry' : 'From '.(in_array($trade->source->value, ['mt5', 'csv']) ? strtoupper($trade->source->value) : $trade->source->label()).'. Read-only.'" class="xl:sticky xl:top-24" data-trade-summary>
                <dl class="space-y-2.5 text-sm">
                    <div class="flex justify-between gap-3"><dt class="text-slate-500 dark:text-slate-400">Account</dt><dd class="text-right font-medium">{{ $trade->tradingAccount?->name }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500 dark:text-slate-400">Entry</dt><dd class="tabular text-right">{{ $num($trade->open_price) }} · {{ $trade->opened_at->timezone($tz)->format('d M H:i') }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500 dark:text-slate-400">Exit</dt><dd class="tabular text-right">{{ $trade->close_price ? $num($trade->close_price).' · '.$trade->closed_at?->timezone($tz)->format('d M H:i') : 'Open' }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500 dark:text-slate-400">Volume</dt><dd class="tabular">{{ $num($trade->volume) }} lots</dd></div>
                    <div class="flex justify-between gap-3 border-t border-slate-100 pt-2.5 font-semibold dark:border-white/[0.06]"><dt>Net P&amp;L</dt><dd><x-ui.money :amount="$trade->status->value === 'closed' ? $trade->net_profit : null" :currency="$cur" signed /></dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500 dark:text-slate-400">R-multiple</dt><dd class="tabular">{{ $trade->r_multiple !== null ? $trade->r_multiple.'R' : '—' }}</dd></div>
                </dl>
                <x-slot:footer>
                    <x-ui.button type="submit" class="w-full" wire:loading.attr="disabled">Save journal</x-ui.button>
                </x-slot:footer>
            </x-ui.card>
        </div>
    </form>
</div>
