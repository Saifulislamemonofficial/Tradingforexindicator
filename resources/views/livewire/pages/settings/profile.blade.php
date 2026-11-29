<div class="space-y-6">
    <x-ui.page-header title="Settings" description="Manage your profile and account." />
    @include('livewire.pages.settings._nav')

    <x-ui.card title="Profile" subtitle="Your name, email and regional preferences.">
        <form wire:submit="updateProfile" class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <x-ui.input label="Full name" name="name" autocomplete="name" required />
            <x-ui.input label="Email" name="email" type="email" autocomplete="email" required
                        hint="Changing your email requires verifying the new address." />
            <x-ui.select label="Timezone" name="timezone">
                @foreach ($timezones as $tz)
                    <option value="{{ $tz }}">{{ $tz }}</option>
                @endforeach
            </x-ui.select>
            <x-ui.select label="Base currency" name="base_currency">
                @foreach ($currencies as $currency)
                    <option value="{{ $currency }}">{{ $currency }}</option>
                @endforeach
            </x-ui.select>
            <div class="flex items-center gap-3 sm:col-span-2">
                <x-ui.button type="submit" wire:loading.attr="disabled">Save changes</x-ui.button>
                <span x-data="{ shown: false }" x-on:profile-saved.window="shown = true; setTimeout(() => shown = false, 2500)"
                      x-show="shown" x-transition x-cloak class="text-sm text-emerald-600 dark:text-emerald-400">Saved.</span>
            </div>
        </form>
    </x-ui.card>

    <x-ui.card title="Emails" subtitle="Payment, invoice and support emails are always sent.">
        <label class="flex items-start gap-3 text-sm">
            <input type="checkbox" wire:model.live="product_emails" class="mt-0.5 rounded border-slate-300 text-brand-600 focus:ring-brand-500 dark:border-white/20 dark:bg-white/5" data-product-emails>
            <span><span class="font-medium">Renewal reminders</span><span class="block text-slate-500 dark:text-slate-400">A reminder 7 days and 1 day before a paid plan ends,.</span></span>
        </label>
    </x-ui.card>

    <x-ui.card title="Delete account" subtitle="Permanently remove your account and all trading data.">
        <div x-data="{ confirming: {{ $errors->has('delete_password') ? 'true' : 'false' }} }">
            <p class="text-sm text-slate-600 dark:text-slate-300">This deletes your trading accounts, trades, notes, screenshots, strategies and settings. It cannot be undone.</p>
            <x-ui.button variant="danger" class="mt-4" x-show="! confirming" x-on:click="confirming = true">Delete account</x-ui.button>
            <form x-show="confirming" x-cloak wire:submit="deleteAccount" class="mt-4 max-w-sm space-y-3">
                <x-ui.input label="Confirm with your password" name="delete_password" type="password" autocomplete="current-password" />
                <div class="flex gap-2">
                    <x-ui.button type="submit" variant="danger">Permanently delete</x-ui.button>
                    <x-ui.button variant="ghost" x-on:click="confirming = false">Cancel</x-ui.button>
                </div>
            </form>
        </div>
    </x-ui.card>
</div>
