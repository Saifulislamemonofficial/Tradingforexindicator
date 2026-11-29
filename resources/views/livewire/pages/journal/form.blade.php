<div class="space-y-6">
    <x-ui.page-header :title="$editing ? 'Edit trade' : 'Add trade'" description="Profit, risk and R-multiple are calculated from the instrument specification.">
        <x-slot:actions>
            <x-ui.button variant="secondary" :href="$editing ? route('journal.show', $form->trade) : route('journal.index')" wire:navigate>Cancel</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <form wire:submit="save" class="grid grid-cols-1 gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <x-ui.card title="Trade">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <x-ui.select label="Trading account" name="form.trading_account_id" live>
                        @foreach ($accounts as $a)
                            <option value="{{ $a->id }}">{{ $a->name }} ({{ $a->broker->name }}, {{ $a->currency }})</option>
                        @endforeach
                    </x-ui.select>
                    <div>
                        <x-ui.input label="Symbol" name="form.symbol" list="instrument-list" live placeholder="EURUSD, XAUUSD, BTCUSD, NAS100" autocomplete="off" />
                        <datalist id="instrument-list">
                            @foreach ($instruments as $i)<option value="{{ $i->symbol }}">{{ $i->name }}</option>@endforeach
                        </datalist>
                        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400" data-instrument>
                            @if ($instrument)
                                {{ $instrument->asset_class->label() }} · contract {{ rtrim(rtrim($instrument->contract_size, '0'), '.') }} · pip {{ rtrim(rtrim($instrument->pip_size, '0'), '.') }}
                            @elseif ($form->symbol !== '')
                                <span class="text-amber-600">Unknown symbol. <a href="{{ route('instruments.index') }}" wire:navigate class="underline">Add its specification</a>.</span>
                            @endif
                        </p>
                    </div>
                    <div>
                        <p class="block text-sm font-medium text-slate-700 dark:text-slate-200">Broker</p>
                        <p class="mt-1.5 rounded-xl bg-slate-50 px-3 py-2 text-sm text-slate-600 dark:bg-white/5 dark:text-slate-300">{{ $account?->broker?->name ?? '—' }}</p>
                    </div>
                    <x-ui.select label="Direction" name="form.direction" live>
                        <option value="buy">Buy</option><option value="sell">Sell</option>
                    </x-ui.select>
                    <x-ui.select label="Status" name="form.status" live>
                        <option value="closed">Closed</option><option value="open">Open</option>
                    </x-ui.select>
                    <x-ui.input label="Volume (lots)" name="form.volume" inputmode="decimal" live placeholder="0.10" />
                    <x-ui.input label="Entry time" name="form.opened_at" type="datetime-local" />
                    @if ($form->status === 'closed')
                        <x-ui.input label="Exit time" name="form.closed_at" type="datetime-local" />
                    @endif
                    <x-ui.input label="Ticket (optional)" name="form.broker_ticket" placeholder="Auto-generated if empty" />
                </div>
            </x-ui.card>

            <x-ui.card title="Prices">
                <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
                    <x-ui.input label="Entry price" name="form.open_price" inputmode="decimal" live />
                    @if ($form->status === 'closed')
                        <x-ui.input label="Exit price" name="form.close_price" inputmode="decimal" live />
                    @endif
                    <x-ui.input label="Stop loss" name="form.stop_loss" inputmode="decimal" live />
                    <x-ui.input label="Take profit" name="form.take_profit" inputmode="decimal" live />
                </div>
            </x-ui.card>

            <x-ui.card title="Costs & overrides" subtitle="Commission and swap are signed: enter costs as negative numbers (e.g. -7.00).">
                <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
                    @if ($form->status === 'closed')
                        <x-ui.input label="Commission" name="form.commission" inputmode="decimal" live placeholder="0.00" />
                        <x-ui.input label="Swap" name="form.swap" inputmode="decimal" live placeholder="0.00" />
                        <x-ui.input label="Gross profit (optional)" name="form.gross_profit" inputmode="decimal" live placeholder="Calculated" hint="Only to use the broker-reported value." />
                    @endif
                    <x-ui.input label="Initial risk (optional)" name="form.risk_amount" inputmode="decimal" live placeholder="From stop loss" />
                    @if ($needsConversion)
                        <x-ui.input label="{{ $instrument->quote_currency }}→{{ $account->currency }} rate" name="form.conversion_rate" inputmode="decimal" live hint="Needed because neither currency of the pair is your account currency." />
                    @endif
                </div>
            </x-ui.card>

            <x-ui.card title="Journal">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div class="space-y-2">
                        <x-ui.select label="Strategy" name="form.trading_strategy_id">
                            <option value="">No strategy</option>
                            @foreach ($strategies as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach
                        </x-ui.select>
                        <x-ui.input label="…or create a new strategy" name="form.new_strategy" placeholder="e.g. London Breakout" />
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <x-ui.select label="Emotional state" name="form.emotion">
                            <option value="">Not set</option>
                            @foreach ($emotions as $e)<option value="{{ $e }}">{{ ucfirst($e) }}</option>@endforeach
                        </x-ui.select>
                        <x-ui.select label="Execution rating" name="form.rating">
                            <option value="">Not rated</option>
                            @foreach (range(1, 5) as $r)<option value="{{ $r }}">{{ str_repeat('★', $r) }}</option>@endforeach
                        </x-ui.select>
                        <div class="col-span-2"><x-ui.input label="Tags" name="form.tags" placeholder="a-plus-setup, news, trend" hint="Comma separated." /></div>
                    </div>
                    <x-ui.textarea label="Entry reason" name="form.entry_reason" />
                    <x-ui.textarea label="Exit reason" name="form.exit_reason" />
                    <x-ui.textarea label="Mistakes" name="form.mistakes" />
                    <x-ui.textarea label="Lessons learned" name="form.lessons_learned" />
                    <div class="sm:col-span-2"><x-ui.textarea label="Personal notes" name="form.personal_notes" rows="4" /></div>
                </div>
            </x-ui.card>

            <x-ui.card title="Screenshots" subtitle="PNG, JPG or WebP, up to 5 MB each. Stored privately.">
                @if ($existingScreenshots->isNotEmpty())
                    <div class="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
                        @foreach ($existingScreenshots as $shot)
                            <figure wire:key="shot-{{ $shot->public_id }}" class="group relative overflow-hidden rounded-xl border border-slate-200 dark:border-white/10">
                                <img src="{{ route('screenshots.show', $shot) }}" alt="{{ $shot->caption ?? 'Trade screenshot' }}" class="aspect-video w-full object-cover" loading="lazy">
                                <button type="button" wire:click="deleteScreenshot('{{ $shot->public_id }}')" wire:confirm="Delete this screenshot?" class="absolute right-1 top-1 rounded-lg bg-slate-900/70 px-2 py-0.5 text-xs text-white">Remove</button>
                            </figure>
                        @endforeach
                    </div>
                @endif
                <input type="file" wire:model="screenshots" multiple accept="image/png,image/jpeg,image/webp"
                       class="block w-full text-sm text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-brand-50 file:px-3 file:py-1.5 file:text-sm file:font-medium file:text-brand-700 dark:text-slate-300 dark:file:bg-brand-500/10 dark:file:text-brand-300">
                <div wire:loading wire:target="screenshots" class="mt-2 text-xs text-slate-500">Uploading…</div>
                @error('screenshots')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                @error('screenshots.*')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                @if ($screenshots)
                    <div class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-4">
                        @foreach ($screenshots as $i => $file)
                            <div class="relative overflow-hidden rounded-xl border border-slate-200 dark:border-white/10">
                                @if (method_exists($file, 'isPreviewable') && $file->isPreviewable())
                                    <img src="{{ $file->temporaryUrl() }}" alt="Upload preview" class="aspect-video w-full object-cover">
                                @endif
                                <button type="button" wire:click="removeUpload({{ $i }})" class="absolute right-1 top-1 rounded-lg bg-slate-900/70 px-2 py-0.5 text-xs text-white">Remove</button>
                            </div>
                        @endforeach
                    </div>
                @endif
            </x-ui.card>
        </div>

        {{-- Calculation summary --}}
        <div class="space-y-6">
            <x-ui.card title="Calculated" subtitle="Updates as you type" class="xl:sticky xl:top-24" data-preview>
                @php($cur = $account?->currency ?? 'USD')
                <dl class="space-y-3 text-sm">
                    <div class="flex justify-between"><dt class="text-slate-500 dark:text-slate-400">Gross profit</dt><dd class="font-medium"><x-ui.money :amount="$preview?->grossProfit" :currency="$cur" signed /></dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500 dark:text-slate-400">Net profit/loss</dt><dd class="text-base font-semibold" data-preview-net><x-ui.money :amount="$preview?->netProfit" :currency="$cur" signed /></dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500 dark:text-slate-400">Initial risk</dt><dd class="font-medium"><x-ui.money :amount="$preview?->riskAmount" :currency="$cur" /></dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500 dark:text-slate-400">R-multiple</dt><dd class="tabular font-medium">{{ $preview?->rMultiple !== null ? $preview->rMultiple.'R' : '—' }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500 dark:text-slate-400">Pips / points</dt><dd class="tabular font-medium">{{ $preview?->pips ?? '—' }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500 dark:text-slate-400">Planned reward:risk</dt><dd class="tabular font-medium">{{ $preview?->plannedRiskReward ? '1:'.$preview->plannedRiskReward : '—' }}</dd></div>
                </dl>
                @if ($preview && $preview->warnings)
                    <ul class="mt-4 space-y-1 text-xs text-amber-600 dark:text-amber-400">
                        @foreach ($preview->warnings as $w)<li>{{ $w }}</li>@endforeach
                    </ul>
                @endif
                <x-slot:footer>
                    <x-ui.button type="submit" class="w-full" wire:loading.attr="disabled">{{ $editing ? 'Save changes' : 'Save trade' }}</x-ui.button>
                </x-slot:footer>
            </x-ui.card>
        </div>
    </form>
</div>
