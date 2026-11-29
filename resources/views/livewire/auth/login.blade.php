<div>
    <h1 class="text-xl font-semibold tracking-tight">Welcome back</h1>
    <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Log in to your trading journal.</p>

    @if (session('status'))
        <x-ui.alert type="success" class="mt-5">{{ session('status') }}</x-ui.alert>
    @endif
    @if (session('suspended'))
        <x-ui.alert type="danger" class="mt-5">{{ session('suspended') }}</x-ui.alert>
    @endif

    <form wire:submit="login" class="mt-6 space-y-4">
        <x-ui.input label="Email" name="email" type="email" autocomplete="email" required autofocus />
        <div>
            <x-ui.input label="Password" name="password" type="password" autocomplete="current-password" required />
            <div class="mt-2 text-right">
                <a href="{{ route('password.request') }}" wire:navigate class="text-xs font-medium text-brand-600 hover:text-brand-700 dark:text-brand-300">Forgot password?</a>
            </div>
        </div>
        <label class="flex items-center gap-2 text-sm text-slate-600 dark:text-slate-300">
            <input type="checkbox" wire:model="remember" class="rounded border-slate-300 text-brand-600 focus:ring-brand-500 dark:border-white/20 dark:bg-white/5">
            Remember me
        </label>
        <x-ui.button type="submit" class="w-full" wire:loading.attr="disabled">Log in</x-ui.button>
    </form>

    @if (app(\App\Services\PlatformSettings::class)->registrationOpen())
    <p class="mt-6 text-center text-sm text-slate-500 dark:text-slate-400">
        New to {{ config('tradepilot.name') }}?
        <a href="{{ route('register') }}" wire:navigate class="font-medium text-brand-600 hover:text-brand-700 dark:text-brand-300">Create an account</a>
    </p>
    @endif
</div>
