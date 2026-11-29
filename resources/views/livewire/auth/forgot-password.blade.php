<div>
    <h1 class="text-xl font-semibold tracking-tight">Reset your password</h1>
    <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Enter your email and we will send you a reset link.</p>

    @if ($sent)
        <x-ui.alert type="success" class="mt-5">If an account exists for that email, a password reset link is on its way.</x-ui.alert>
    @endif

    <form wire:submit="sendResetLink" class="mt-6 space-y-4">
        <x-ui.input label="Email" name="email" type="email" autocomplete="email" required autofocus />
        <x-ui.button type="submit" class="w-full" wire:loading.attr="disabled">Email reset link</x-ui.button>
    </form>

    <p class="mt-6 text-center text-sm">
        <a href="{{ route('login') }}" wire:navigate class="font-medium text-brand-600 hover:text-brand-700 dark:text-brand-300">Back to log in</a>
    </p>
</div>
