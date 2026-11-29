<div x-data x-init="$wire.timezone = Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC'">
    <h1 class="text-xl font-semibold tracking-tight">Create your account</h1>
    <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Start journaling and measuring your trading.</p>

    <form wire:submit="register" class="mt-6 space-y-4">
        <x-ui.input label="Full name" name="name" autocomplete="name" required autofocus />
        <x-ui.input label="Email" name="email" type="email" autocomplete="email" required />
        <x-ui.input label="Password" name="password" type="password" autocomplete="new-password" required
                    hint="At least 10 characters with upper and lower case letters and a number." />
        <x-ui.input label="Confirm password" name="password_confirmation" type="password" autocomplete="new-password" required />

        <div>
            <label class="flex items-start gap-2 text-sm text-slate-600 dark:text-slate-300">
                <input type="checkbox" wire:model="terms" class="mt-0.5 rounded border-slate-300 text-brand-600 focus:ring-brand-500 dark:border-white/20 dark:bg-white/5">
                <span>I agree to the Terms of Service and understand that trading involves risk.</span>
            </label>
            @error('terms') <p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p> @enderror
        </div>

        <x-ui.button type="submit" class="w-full" wire:loading.attr="disabled">Create account</x-ui.button>
    </form>

    <p class="mt-6 text-center text-sm text-slate-500 dark:text-slate-400">
        Already have an account?
        <a href="{{ route('login') }}" wire:navigate class="font-medium text-brand-600 hover:text-brand-700 dark:text-brand-300">Log in</a>
    </p>
</div>
