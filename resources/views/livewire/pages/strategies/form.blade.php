<div class="space-y-6">
    <x-ui.page-header :title="$editing ? 'Edit strategy' : 'New strategy'" description="Write the rules down so every trade can be checked against them.">
        <x-slot:actions>
            <x-ui.button variant="secondary" :href="$editing ? route('strategies.show', $form->strategy) : route('strategies.index')" wire:navigate>Cancel</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <form wire:submit="save" class="grid grid-cols-1 gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <x-ui.card title="Strategy">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2"><x-ui.input label="Name" name="form.name" placeholder="e.g. London Breakout" maxlength="100" /></div>
                    <x-ui.select label="Main timeframe" name="form.timeframe">
                        <option value="">Any</option>
                        @foreach ($timeframes as $tf)<option value="{{ $tf }}">{{ $tf }}</option>@endforeach
                    </x-ui.select>
                    <x-ui.input label="Symbols" name="form.symbols" placeholder="EURUSD, XAUUSD, BTCUSD" hint="Comma separated." />
                    <div class="sm:col-span-2"><x-ui.textarea label="Description" name="form.description" rows="2" /></div>
                </div>
            </x-ui.card>
            <x-ui.card title="Rules">
                <div class="grid grid-cols-1 gap-4">
                    <x-ui.textarea label="Entry rules" name="form.entry_rules" rows="4" hint="The conditions that must all be true before you enter." />
                    <x-ui.textarea label="Exit rules" name="form.exit_rules" rows="4" hint="Take profit, stop loss and trailing logic." />
                    <x-ui.textarea label="Risk rules" name="form.risk_rules" rows="3" hint="e.g. 1% per trade, no trades 15 minutes before high-impact news." />
                </div>
            </x-ui.card>
        </div>
        <div>
            <x-ui.card title="Status" class="xl:sticky xl:top-24">
                <label class="flex items-start gap-3 text-sm">
                    <input type="checkbox" wire:model="form.is_active" class="mt-0.5 size-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500 dark:border-white/20 dark:bg-white/5">
                    <span><span class="font-medium text-slate-800 dark:text-slate-100">Active</span><span class="block text-xs text-slate-500 dark:text-slate-400">Archived strategies keep their statistics but are hidden when journaling new trades.</span></span>
                </label>
                <x-slot:footer>
                    <x-ui.button type="submit" class="w-full" wire:loading.attr="disabled">{{ $editing ? 'Save changes' : 'Create strategy' }}</x-ui.button>
                </x-slot:footer>
            </x-ui.card>
        </div>
    </form>
</div>
