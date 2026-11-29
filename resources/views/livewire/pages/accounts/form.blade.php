<div class="space-y-6">
    <x-ui.page-header :title="$editing ? 'Edit trading account' : 'Add trading account'" description="Account details only. TradePilot never asks for your broker trading password.">
        <x-slot:actions>
            <x-ui.button variant="secondary" :href="route('accounts.index')" wire:navigate>Cancel</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <x-ui.alert type="info" title="Your broker password stays with you">
        The MT5 bridge runs on your own computer next to your logged-in MetaTrader terminal and sends read-only data with a revocable token. It can never place or close trades.
    </x-ui.alert>

    <form wire:submit="save" class="space-y-6">
        <x-ui.card title="Broker & platform">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <x-ui.select label="Broker" name="form.broker_id" live>
                    @foreach ($brokers as $broker)
                        <option value="{{ $broker->id }}">{{ $broker->name }}</option>
                    @endforeach
                </x-ui.select>
                <x-ui.select label="Platform" name="form.platform" live>
                    @foreach ($platforms as $platform)
                        <option value="{{ $platform->value }}">{{ $platform->label() }}</option>
                    @endforeach
                </x-ui.select>
                <x-ui.select label="Data source" name="form.connector" live>
                    @foreach ($connectors as $connector)
                        <option value="{{ $connector->type()->value }}">{{ $connector->label() }}</option>
                    @endforeach
                </x-ui.select>
            </div>
            <div class="mt-3 space-y-1 text-xs text-slate-500 dark:text-slate-400">
                @if ($form->platform === 'mt4')
                    <p>MT4 has no automatic bridge. MT4 accounts are updated by CSV statement import.</p>
                @endif
                @if ($exnessApiDisabled && $form->broker_id && optional($brokers->firstWhere('id', $form->broker_id))->supports_proprietary_api)
                    <p>The optional Exness proprietary API connector is not available yet. MT5 is the primary connector.</p>
                @endif
            </div>
            @if ($form->connector === 'mt5')
                <div class="mt-4 max-w-xs">
                    <x-ui.select label="Bridge type" name="form.bridge_type">
                        @foreach ($bridgeTypes as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </x-ui.select>
                </div>
            @endif
        </x-ui.card>

        <x-ui.card title="Account details">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <x-ui.input label="Nickname" name="form.name" placeholder="e.g. Exness Gold Scalping" maxlength="100" />
                <x-ui.input label="Account number (login)" name="form.account_number" inputmode="numeric" autocomplete="off" />
                <x-ui.input label="Server name" name="form.server" placeholder="e.g. Exness-MT5Real8 or XMGlobal-MT5 2" autocomplete="off"
                            :hint="$form->connector === 'mt5' ? 'Shown in MT5 under File → Login to Trade Account.' : 'Optional for CSV accounts.'" />
                <div class="grid grid-cols-2 gap-4">
                    <x-ui.select label="Account type" name="form.account_type">
                        @foreach ($accountTypes as $type)
                            <option value="{{ $type->value }}">{{ $type->label() }}</option>
                        @endforeach
                    </x-ui.select>
                    <x-ui.select label="Currency" name="form.currency">
                        @foreach ($currencies as $currency)
                            <option value="{{ $currency }}">{{ $currency }}</option>
                        @endforeach
                    </x-ui.select>
                </div>
                <x-ui.input label="Leverage (optional)" name="form.leverage" type="number" min="1" max="5000" placeholder="e.g. 500" />
                <label class="flex items-center gap-2 self-end pb-2 text-sm text-slate-600 dark:text-slate-300">
                    <input type="checkbox" wire:model="form.is_active" class="rounded border-slate-300 text-brand-600 focus:ring-brand-500 dark:border-white/20 dark:bg-white/5">
                    Account is active
                </label>
            </div>
        </x-ui.card>

        <x-ui.card title="Balances" :subtitle="$balancesLocked ? 'Balance and equity are updated by the MT5 bridge.' : 'Current values default to the starting balance. The MT5 bridge will keep them updated once connected.'">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <x-ui.input label="Starting balance" name="form.initial_balance" inputmode="decimal" placeholder="0.00" />
                <x-ui.input label="Current balance" name="form.current_balance" inputmode="decimal" placeholder="Same as starting" :disabled="$balancesLocked" />
                <x-ui.input label="Current equity" name="form.current_equity" inputmode="decimal" placeholder="Same as balance" :disabled="$balancesLocked" />
            </div>
        </x-ui.card>

        <div class="flex justify-end gap-2">
            <x-ui.button variant="secondary" :href="route('accounts.index')" wire:navigate>Cancel</x-ui.button>
            <x-ui.button type="submit" wire:loading.attr="disabled">{{ $editing ? 'Save changes' : 'Add account' }}</x-ui.button>
        </div>
    </form>
</div>
