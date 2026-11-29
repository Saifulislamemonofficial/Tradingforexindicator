@php($num = fn ($v) => str_contains((string) $v, '.') ? rtrim(rtrim((string) $v, '0'), '.') : (string) $v)
<div class="space-y-6">
    <x-ui.page-header title="Instruments" description="Contract specifications used for profit, risk and R-multiple calculations. Brokers differ: set your own value for any symbol.">
        <x-slot:actions>
            <x-ui.button wire:click="create" icon="chart-bar">Add instrument</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    @if (session('status'))<x-ui.alert type="success">{{ session('status') }}</x-ui.alert>@endif

    @if ($editing)
        <x-ui.card :title="$editingId ? 'Edit '.$symbol : ($symbol ? 'Custom specification for '.$symbol : 'New instrument')" subtitle="Your values apply only to your account.">
            <form wire:submit="save" class="grid grid-cols-2 gap-4 lg:grid-cols-4">
                <x-ui.input label="Symbol" name="symbol" :readonly="$editingId !== null" />
                <x-ui.input label="Name" name="name" />
                <x-ui.select label="Asset class" name="asset_class">
                    @foreach ($assetClasses as $c)<option value="{{ $c->value }}">{{ $c->label() }}</option>@endforeach
                </x-ui.select>
                <x-ui.input label="Contract size" name="contract_size" inputmode="decimal" hint="Units per 1.00 lot (EURUSD 100000, XAUUSD 100)." />
                <x-ui.input label="Base currency" name="base_currency" placeholder="EUR (blank for indices)" />
                <x-ui.input label="Quote currency" name="quote_currency" hint="Currency the profit is earned in." />
                <x-ui.input label="Pip / point size" name="pip_size" inputmode="decimal" />
                <x-ui.input label="Price digits" name="price_digits" type="number" min="0" max="8" />
                <div class="col-span-2 flex gap-2 lg:col-span-4">
                    <x-ui.button type="submit">Save</x-ui.button>
                    <x-ui.button variant="ghost" wire:click="cancel">Cancel</x-ui.button>
                </div>
            </form>
        </x-ui.card>
    @endif

    <x-ui.card :padding="false">
        <div class="flex flex-wrap gap-2 border-b border-slate-100 p-4 dark:border-white/[0.06]">
            <x-ui.button size="sm" :variant="$assetClass === '' ? 'primary' : 'secondary'" wire:click="$set('assetClass', '')">All</x-ui.button>
            @foreach ($assetClasses as $c)
                <x-ui.button size="sm" :variant="$assetClass === $c->value ? 'primary' : 'secondary'" wire:click="$set('assetClass', '{{ $c->value }}')">{{ $c->label() }}</x-ui.button>
            @endforeach
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm" data-instruments>
                <thead class="text-left text-xs uppercase tracking-wide text-slate-500 dark:text-slate-400">
                    <tr class="border-b border-slate-100 dark:border-white/[0.06]">
                        <th class="px-4 py-3">Symbol</th><th class="px-4 py-3">Class</th><th class="px-4 py-3">Quote</th>
                        <th class="px-4 py-3 text-right">Contract</th><th class="px-4 py-3 text-right">Pip</th><th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-white/[0.06]">
                    @foreach ($instruments as $i)
                        <tr wire:key="i-{{ $i->id }}">
                            <td class="px-4 py-3"><span class="font-semibold">{{ $i->symbol }}</span> <span class="block text-xs text-slate-500">{{ $i->name }}</span></td>
                            <td class="px-4 py-3">{{ $i->asset_class->label() }}</td>
                            <td class="px-4 py-3">{{ $i->quote_currency }}</td>
                            <td class="tabular px-4 py-3 text-right">{{ $num($i->contract_size) }}</td>
                            <td class="tabular px-4 py-3 text-right">{{ $num($i->pip_size) }}</td>
                            <td class="whitespace-nowrap px-4 py-3 text-right">
                                @unless ($i->isGlobal())<x-ui.badge color="brand">Custom</x-ui.badge>@endunless
                                <x-ui.button size="sm" variant="ghost" wire:click="edit({{ $i->id }})">{{ $i->isGlobal() && ! auth()->user()->is_admin ? 'Customise' : 'Edit' }}</x-ui.button>
                                @unless ($i->isGlobal())
                                    <x-ui.button size="sm" variant="ghost" wire:click="resetToDefault({{ $i->id }})">Reset</x-ui.button>
                                @endunless
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-ui.card>
</div>
