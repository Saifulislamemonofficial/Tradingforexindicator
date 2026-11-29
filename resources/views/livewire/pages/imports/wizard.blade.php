@php
    $steps = ['upload' => 'Upload', 'map' => 'Map columns', 'preview' => 'Preview', 'done' => 'Report'];
    $current = array_search($step, array_keys($steps), true);
    $tz = auth()->user()->timezone;
    $cur = $selectedAccount?->currency ?? 'USD';
    $select = 'mt-1.5 block w-full rounded-xl border-slate-300 bg-white text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500 dark:border-white/10 dark:bg-surface-850 dark:text-white';
@endphp

<div class="space-y-6">
    <x-ui.page-header title="Import trades" description="Import a CSV statement from any broker. Map the columns, check every row, then import. Nothing is saved until you confirm.">
        <x-slot:actions>
            <x-ui.button variant="secondary" :href="route('bridge.download', 'tradepilot_import_template.csv')" icon="arrow-up-tray">Template</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <ol class="grid grid-cols-4 gap-2 text-xs font-medium" data-wizard-steps>
        @foreach ($steps as $key => $label)
            @php($i = $loop->index)
            <li @class([
                'rounded-xl border px-2 py-2 text-center sm:px-3',
                'border-brand-500 bg-brand-50 text-brand-700 dark:bg-brand-500/10 dark:text-brand-200' => $i === $current,
                'border-slate-200 text-slate-600 dark:border-white/10 dark:text-slate-300' => $i < $current,
                'border-dashed border-slate-200 text-slate-400 dark:border-white/10 dark:text-slate-500' => $i > $current,
            ]) @if ($i === $current) aria-current="step" @endif>
                <span class="tabular">{{ $i + 1 }}.</span> {{ $label }}
            </li>
        @endforeach
    </ol>

    @if ($step === 'upload')
        @if ($accounts->isEmpty())
            <x-ui.card>
                <x-ui.empty-state icon="wallet" title="Add a trading account first" description="Imported trades belong to one of your trading accounts.">
                    <x-ui.button :href="route('accounts.create')" wire:navigate>Add account</x-ui.button>
                </x-ui.empty-state>
            </x-ui.card>
        @else
            <x-ui.card title="1. Choose the file" subtitle="CSV (comma, semicolon or tab separated), up to 5 MB and 5,000 trades.">
                <form wire:submit="readFile" class="grid grid-cols-1 gap-4 md:grid-cols-3">
                    <div>
                        <label for="account" class="block text-sm font-medium text-slate-700 dark:text-slate-200">Trading account</label>
                        <select id="account" wire:model.live="account" class="{{ $select }}">
                            @foreach ($accounts as $a)<option value="{{ $a->public_id }}">{{ $a->name }} ({{ $a->broker->name }}, {{ $a->currency }})</option>@endforeach
                        </select>
                        @error('account')<p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="utcOffset" class="block text-sm font-medium text-slate-700 dark:text-slate-200">Statement time zone</label>
                        <select id="utcOffset" wire:model="utcOffset" class="{{ $select }}">
                            @foreach (range(-12, 14) as $h)<option value="{{ $h }}">UTC{{ $h >= 0 ? '+' : '−' }}{{ abs($h) }}</option>@endforeach
                        </select>
                        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Broker server time for MT4/MT5 statements.</p>
                    </div>
                    <div>
                        <label for="file" class="block text-sm font-medium text-slate-700 dark:text-slate-200">CSV file</label>
                        <input id="file" type="file" wire:model="file" accept=".csv,text/csv,text/plain"
                               class="mt-1.5 block w-full text-sm text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-brand-50 file:px-3 file:py-2 file:text-sm file:font-medium file:text-brand-700 dark:text-slate-300 dark:file:bg-brand-500/10 dark:file:text-brand-300">
                        @error('file')<p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
                    </div>
                    <div class="md:col-span-3 flex flex-wrap items-center justify-between gap-3">
                        <p class="text-xs text-slate-500 dark:text-slate-400">Works with the TradePilot template, the Positions table of an MT5 history report, TradePilot exports and most broker statements.</p>
                        <x-ui.button type="submit" icon="arrow-up-tray" wire:loading.attr="disabled" wire:target="file,readFile">Continue</x-ui.button>
                    </div>
                </form>
            </x-ui.card>
        @endif
    @endif

    @if ($step === 'map')
        <form wire:submit="preview" class="space-y-6">
            <x-ui.card title="2. Map the columns" :subtitle="$originalName.' → '.($selectedAccount?->name ?? '')">
                <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                    <div class="md:col-span-3">
                        <label for="headerRow" class="block text-sm font-medium text-slate-700 dark:text-slate-200">Header row</label>
                        <select id="headerRow" wire:model.live="headerRow" class="{{ $select }}">
                            @foreach ($headerChoices as $index => $text)<option value="{{ $index }}">Row {{ $index + 1 }}: {{ $text ?: '(empty)' }}</option>@endforeach
                        </select>
                    </div>
                    @foreach ($labels as $field => $label)
                        <div wire:key="map-{{ $field }}">
                            <label for="mapping-{{ $field }}" class="block text-sm font-medium text-slate-700 dark:text-slate-200">
                                {{ $label }}@if (in_array($field, $required, true))<span class="text-rose-600" aria-hidden="true"> *</span>@endif
                            </label>
                            <select id="mapping-{{ $field }}" wire:model="mapping.{{ $field }}" class="{{ $select }} @error('mapping.'.$field) border-rose-400 @enderror">
                                <option value="">{{ $field === 'ticket' ? 'Not in file (generate an id)' : (in_array($field, $required, true) ? 'Choose a column' : 'Not in file') }}</option>
                                @foreach ($columns as $i => $col)<option value="{{ $i }}">{{ $col }}</option>@endforeach
                            </select>
                            @error('mapping.'.$field)<p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
                        </div>
                    @endforeach
                </div>
            </x-ui.card>

            <x-ui.card title="Format">
                <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                    <div>
                        <label for="dateFormat" class="block text-sm font-medium text-slate-700 dark:text-slate-200">Date format</label>
                        <select id="dateFormat" wire:model="dateFormat" class="{{ $select }}">
                            @foreach ($dateFormats as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label for="utcOffset2" class="block text-sm font-medium text-slate-700 dark:text-slate-200">Statement time zone</label>
                        <select id="utcOffset2" wire:model="utcOffset" class="{{ $select }}">
                            @foreach (range(-12, 14) as $h)<option value="{{ $h }}">UTC{{ $h >= 0 ? '+' : '−' }}{{ abs($h) }}</option>@endforeach
                        </select>
                    </div>
                    <label class="flex items-start gap-3 pt-7 text-sm">
                        <input type="checkbox" wire:model="decimalComma" class="mt-0.5 size-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500 dark:border-white/20 dark:bg-white/5">
                        <span><span class="font-medium text-slate-800 dark:text-slate-100">Decimal comma</span><span class="block text-xs text-slate-500 dark:text-slate-400">Numbers written like 1.234,56</span></span>
                    </label>
                </div>
            </x-ui.card>

            <x-ui.card title="First rows of the file" :padding="false">
                <div class="overflow-x-auto">
                    <table class="w-full whitespace-nowrap text-xs" data-sample>
                        <thead class="text-left text-slate-500 dark:text-slate-400">
                            <tr class="border-b border-slate-100 dark:border-white/[0.06]">
                                @foreach ($columns as $col)<th class="px-3 py-2 font-medium">{{ $col }}</th>@endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 tabular dark:divide-white/[0.06]">
                            @foreach ($sample as $cells)
                                <tr>@foreach ($columns as $i => $col)<td class="px-3 py-2 text-slate-700 dark:text-slate-300">{{ \Illuminate\Support\Str::limit((string) ($cells[$i] ?? ''), 40) }}</td>@endforeach</tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-ui.card>

            <div class="flex flex-wrap justify-between gap-3">
                <x-ui.button variant="ghost" wire:click="startOver">Choose another file</x-ui.button>
                <x-ui.button type="submit" wire:loading.attr="disabled">Check rows</x-ui.button>
            </div>
        </form>
    @endif

    @if ($step === 'preview' && isset($analysis))
        @php($c = $analysis['counts'])
        <div class="grid grid-cols-2 gap-4 lg:grid-cols-4" data-preview-counts>
            <x-ui.stat-card label="Ready to import" :value="number_format($c['valid'])" icon="check-circle" :hint="'Net '.\App\Support\Money::format($analysis['totals']['net'], $cur, signed: true)" />
            <x-ui.stat-card label="Duplicates" :value="number_format($c['duplicate'])" icon="arrow-path" hint="Already on the account or repeated" />
            <x-ui.stat-card label="Errors" :value="number_format($c['invalid'])" icon="exclamation-triangle" hint="Skipped, listed below" />
            <x-ui.stat-card label="Gross / costs" :value="\App\Support\Money::format($analysis['totals']['profit'], $cur, signed: true)" icon="scale"
                            :hint="'Commission '.\App\Support\Money::format($analysis['totals']['commission'], $cur).' · swap '.\App\Support\Money::format($analysis['totals']['swap'], $cur)" />
        </div>

        @foreach ($analysis['warnings'] as $warning)
            <x-ui.alert type="warning">{{ $warning }}</x-ui.alert>
        @endforeach

        <x-ui.card title="3. Check the rows" subtitle="Compare the totals with your statement before importing. Times are shown in your time zone ({{ $tz }})." :padding="false">
            <x-slot:actions>
                <div class="flex flex-wrap gap-1" role="tablist" aria-label="Filter rows">
                    @foreach (['all' => 'All', 'valid' => 'Ready', 'duplicate' => 'Duplicates', 'invalid' => 'Errors'] as $key => $label)
                        <button type="button" role="tab" wire:click="$set('show', '{{ $key }}')" aria-selected="{{ $show === $key ? 'true' : 'false' }}"
                                @class(['rounded-lg px-2.5 py-1 text-xs font-medium', 'bg-brand-600 text-white' => $show === $key, 'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-white/5' => $show !== $key])>{{ $label }}</button>
                    @endforeach
                </div>
            </x-slot:actions>
            <div class="overflow-x-auto">
                <table class="w-full text-sm" data-preview-rows>
                    <thead class="text-left text-xs uppercase tracking-wide text-slate-500 dark:text-slate-400">
                        <tr class="border-b border-slate-100 dark:border-white/[0.06]">
                            <th class="px-3 py-2.5 font-medium">Row</th>
                            <th class="px-3 py-2.5 font-medium">Status</th>
                            <th class="px-3 py-2.5 font-medium">Trade</th>
                            <th class="px-3 py-2.5 font-medium">Open → close</th>
                            <th class="px-3 py-2.5 text-right font-medium">Net</th>
                            <th class="px-3 py-2.5 font-medium">Details</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-white/[0.06]">
                        @forelse ($visible as $r)
                            <tr wire:key="row-{{ $r->rowNumber }}" class="align-top">
                                <td class="tabular px-3 py-2 text-slate-500">{{ $r->rowNumber }}</td>
                                <td class="px-3 py-2">
                                    <x-ui.badge :color="$r->status === 'valid' ? 'profit' : ($r->status === 'duplicate' ? 'amber' : 'loss')">{{ ['valid' => 'Ready', 'duplicate' => 'Duplicate', 'invalid' => 'Error'][$r->status] }}</x-ui.badge>
                                </td>
                                @if ($r->data)
                                    <td class="whitespace-nowrap px-3 py-2"><span class="font-medium">{{ $r->data['stored_symbol'] }}</span> {{ ucfirst($r->data['direction']->value) }} {{ rtrim(rtrim($r->data['volume'], '0'), '.') }} <span class="block text-xs text-slate-500">#{{ $r->data['ticket'] }}</span></td>
                                    <td class="tabular whitespace-nowrap px-3 py-2 text-xs">{{ $r->data['opened_at']->timezone($tz)->format('d M Y H:i') }}<span class="block text-slate-500">{{ $r->data['closed_at']->timezone($tz)->format('d M Y H:i') }}</span></td>
                                    <td class="px-3 py-2 text-right">@if (isset($r->data['net_profit']))<x-ui.money :amount="$r->data['net_profit']" :currency="$cur" signed />@else<span class="text-slate-400">—</span>@endif</td>
                                @else
                                    <td class="px-3 py-2 text-xs text-slate-500" colspan="3">{{ \Illuminate\Support\Str::limit(implode(', ', array_filter(array_map('strval', $r->cells))), 90) }}</td>
                                @endif
                                <td class="px-3 py-2 text-xs {{ $r->status === 'invalid' ? 'text-rose-700 dark:text-rose-300' : 'text-slate-600 dark:text-slate-300' }}">{{ $r->error ?? ($r->data['instrument'] ? '' : 'No instrument spec: pips and risk not calculated.') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-4 py-6 text-center text-sm text-slate-500">No rows in this view.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if (count($analysis['rows']) > $visible->count() && $visible->count() === \App\Livewire\Pages\Imports\Wizard::PREVIEW_LIMIT)
                <p class="border-t border-slate-100 px-4 py-2 text-xs text-slate-500 dark:border-white/[0.06]">Showing the first {{ \App\Livewire\Pages\Imports\Wizard::PREVIEW_LIMIT }} rows of this view. All rows are checked and the full list is in the import report.</p>
            @endif
        </x-ui.card>

        <div class="flex flex-wrap justify-between gap-3">
            <x-ui.button variant="ghost" wire:click="backToMapping">Back to mapping</x-ui.button>
            <x-ui.button wire:click="import" wire:loading.attr="disabled" :disabled="$c['valid'] === 0" data-confirm-import>
                Import {{ number_format($c['valid']) }} {{ str('trade')->plural($c['valid']) }}
            </x-ui.button>
        </div>
    @endif

    @if ($step === 'done' && isset($run))
        <x-ui.card title="4. Import report" :subtitle="$run->message">
            <div class="grid grid-cols-2 gap-4 sm:grid-cols-4" data-import-result>
                @foreach (['received' => 'Rows read', 'created' => 'Trades imported', 'skipped' => 'Skipped', 'warnings' => 'Warnings'] as $key => $label)
                    <div class="rounded-xl bg-slate-50 p-3 dark:bg-white/5">
                        <p class="text-xs text-slate-500 dark:text-slate-400">{{ $label }}</p>
                        <p class="tabular mt-1 text-xl font-semibold">{{ $key === 'warnings' ? count($run->warnings ?? []) : $run->{$key} }}</p>
                    </div>
                @endforeach
            </div>
            @if ($run->warnings)
                <ul class="mt-4 max-h-64 list-disc space-y-1 overflow-y-auto rounded-xl bg-amber-50 p-3 pl-7 text-xs text-amber-900 dark:bg-amber-500/10 dark:text-amber-100">
                    @foreach ($run->warnings as $warning)<li>{{ $warning }}</li>@endforeach
                </ul>
            @endif
            <x-slot:footer>
                <div class="flex flex-wrap gap-2">
                    <x-ui.button :href="route('imports.report', $run)" variant="secondary" icon="document-chart-bar">Download row report (CSV)</x-ui.button>
                    <x-ui.button :href="route('journal.index', ['account' => $selectedAccount?->public_id])" wire:navigate variant="secondary" icon="book-open">Open journal</x-ui.button>
                    <x-ui.button wire:click="startOver">Import another file</x-ui.button>
                </div>
            </x-slot:footer>
        </x-ui.card>
    @endif
</div>
