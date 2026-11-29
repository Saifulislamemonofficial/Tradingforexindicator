<div>
    <h1 class="text-xl font-semibold tracking-tight">Confirm your password</h1>
    <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">This is a secure area. Please enter your password to continue.</p>

    <form wire:submit="confirm" class="mt-6 space-y-4">
        <x-ui.input label="Password" name="password" type="password" autocomplete="current-password" required autofocus />
        <x-ui.button type="submit" class="w-full" wire:loading.attr="disabled">Confirm</x-ui.button>
    </form>
</div>
