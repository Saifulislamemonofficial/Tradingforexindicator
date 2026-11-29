<div class="space-y-6">
    <x-ui.page-header title="Platform settings" description="Changes apply immediately for everyone." />

    @if (session('status'))
        <x-ui.alert type="success">{{ session('status') }}</x-ui.alert>
    @endif

    <form wire:submit="save" class="space-y-6" data-settings-form>
        <x-ui.card title="General">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <label class="flex items-start gap-3 text-sm">
                    <input type="checkbox" wire:model="registration_open" class="mt-0.5 rounded border-slate-300 text-brand-600 dark:border-white/20 dark:bg-white/5">
                    <span><span class="font-medium">Allow new registrations</span><span class="block text-xs text-slate-500 dark:text-slate-400">When off, the sign-up page is closed. Existing users can still sign in.</span></span>
                </label>
                <x-ui.input label="Support email" name="support_email" type="email" hint="Shown on billing pages and invoices." />
                <div class="md:col-span-2"><x-ui.textarea label="Announcement banner" name="announcement" rows="2" hint="Shown at the top of every page for signed-in users. Leave empty to hide." /></div>
            </div>
        </x-ui.card>

        <x-ui.card title="Offline payments" subtitle="Customers pay to these accounts and submit the transaction ID. Nothing is activated until you approve it in Payments.">
            <label class="flex items-start gap-3 text-sm">
                <input type="checkbox" wire:model="payments_enabled" class="mt-0.5 rounded border-slate-300 text-brand-600 dark:border-white/20 dark:bg-white/5">
                <span><span class="font-medium">Accept payments</span><span class="block text-xs text-slate-500 dark:text-slate-400">Turn off to hide the payment page (for example while you are away).</span></span>
            </label>
            <div class="mt-4"><x-ui.textarea label="General instructions" name="payment_instructions" rows="2" /></div>

            <div class="mt-6 grid grid-cols-1 gap-4 lg:grid-cols-3" data-payment-methods>
                @foreach ($methods as $i => $m)
                    <div class="space-y-3 rounded-xl border border-slate-200 p-4 dark:border-white/10" wire:key="method-{{ $m['key'] }}">
                        <label class="flex items-center justify-between gap-2 text-sm font-medium">
                            <span>{{ $m['name'] ?: $m['key'] }}</span>
                            <span class="flex items-center gap-2 text-xs font-normal"><input type="checkbox" wire:model="methods.{{ $i }}.enabled" class="rounded border-slate-300 text-brand-600 dark:border-white/20 dark:bg-white/5"> Enabled</span>
                        </label>
                        <x-ui.input label="Display name" name="methods.{{ $i }}.name" />
                        <x-ui.input label="{{ $m['key'] === 'bank' ? 'Bank, account name and number' : 'Wallet number' }}" name="methods.{{ $i }}.account" />
                        <x-ui.textarea label="Instructions" name="methods.{{ $i }}.instructions" rows="3" />
                    </div>
                @endforeach
            </div>
        </x-ui.card>

        <div class="flex justify-end"><x-ui.button type="submit" wire:loading.attr="disabled">Save settings</x-ui.button></div>
    </form>
</div>
