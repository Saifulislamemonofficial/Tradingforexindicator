<div>
    <h1 class="text-xl font-semibold tracking-tight">Choose a new password</h1>

    <form wire:submit="resetPassword" class="mt-6 space-y-4">
        <x-ui.input label="Email" name="email" type="email" autocomplete="email" required />
        <x-ui.input label="New password" name="password" type="password" autocomplete="new-password" required
                    hint="At least 10 characters with upper and lower case letters and a number." />
        <x-ui.input label="Confirm password" name="password_confirmation" type="password" autocomplete="new-password" required />
        <x-ui.button type="submit" class="w-full" wire:loading.attr="disabled">Reset password</x-ui.button>
    </form>
</div>
