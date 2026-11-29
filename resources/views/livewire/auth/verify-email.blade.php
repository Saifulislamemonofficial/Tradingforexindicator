<div>
    <span class="grid size-12 place-items-center rounded-2xl bg-brand-50 text-brand-600 dark:bg-brand-500/10 dark:text-brand-300">
        <x-ui.icon name="information-circle" class="size-6" />
    </span>
    <h1 class="mt-4 text-xl font-semibold tracking-tight">Verify your email</h1>
    <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
        We sent a verification link to <span class="font-medium text-slate-700 dark:text-slate-200">{{ auth()->user()->email }}</span>.
        Click it to activate your account.
    </p>

    @if ($resent)
        <x-ui.alert type="success" class="mt-5">A new verification link has been sent.</x-ui.alert>
    @endif
    @error('resend')
        <x-ui.alert type="danger" class="mt-5">{{ $message }}</x-ui.alert>
    @enderror

    <div class="mt-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <x-ui.button wire:click="resend" wire:loading.attr="disabled">Resend email</x-ui.button>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <x-ui.button type="submit" variant="ghost">Log out</x-ui.button>
        </form>
    </div>
</div>
