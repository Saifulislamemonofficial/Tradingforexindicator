<div class="space-y-6">
    <x-ui.page-header title="Settings" description="Manage your profile and account." />
    @include('livewire.pages.settings._nav')

    <x-ui.card title="Update password" subtitle="Changing your password signs you out on other devices.">
        <form wire:submit="updatePassword" class="max-w-md space-y-4">
            <x-ui.input label="Current password" name="current_password" type="password" autocomplete="current-password" required />
            <x-ui.input label="New password" name="password" type="password" autocomplete="new-password" required
                        hint="At least 10 characters with upper and lower case letters and a number." />
            <x-ui.input label="Confirm new password" name="password_confirmation" type="password" autocomplete="new-password" required />
            <div class="flex items-center gap-3">
                <x-ui.button type="submit" wire:loading.attr="disabled">Update password</x-ui.button>
                <span x-data="{ shown: false }" x-on:password-saved.window="shown = true; setTimeout(() => shown = false, 2500)"
                      x-show="shown" x-transition x-cloak class="text-sm text-emerald-600 dark:text-emerald-400">Password updated.</span>
            </div>
        </form>
    </x-ui.card>
</div>
