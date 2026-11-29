<?php

namespace App\Livewire\Pages\Settings;

use App\Services\ActivityLogger;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Password')]
class Password extends Component
{
    public string $current_password = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function updatePassword(ActivityLogger $logger): void
    {
        try {
            $validated = $this->validate([
                'current_password' => ['required', 'string', 'current_password'],
                'password' => ['required', 'string', 'confirmed', 'different:current_password', PasswordRule::defaults()],
            ]);
        } catch (ValidationException $e) {
            $this->reset('current_password', 'password', 'password_confirmation');

            throw $e;
        }

        $user = Auth::user();
        $user->update(['password' => $validated['password']]);

        // Sign out other browsers/devices that still hold the old password hash.
        Auth::logoutOtherDevices($validated['password']);
        session()->put('password_hash_web', $user->getAuthPassword());

        $logger->log('auth.password_changed', $user);

        $this->reset('current_password', 'password', 'password_confirmation');
        $this->dispatch('password-saved');
    }

    public function render()
    {
        return view('livewire.pages.settings.password');
    }
}
