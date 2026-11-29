<?php

namespace App\Livewire\Auth;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Re-enter the password before sensitive areas (the admin panel).
 */
#[Layout('components.layouts.guest')]
#[Title('Confirm password')]
class ConfirmPassword extends Component
{
    public string $password = '';

    public function confirm(): void
    {
        $this->validate(['password' => ['required', 'string']]);
        $key = 'confirm-password|'.Auth::id();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['password' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($key), 'minutes' => 1])]);
        }

        if (! Auth::guard('web')->validate(['email' => Auth::user()->email, 'password' => $this->password])) {
            RateLimiter::hit($key, 60);
            $this->reset('password');
            throw ValidationException::withMessages(['password' => __('auth.password')]);
        }

        RateLimiter::clear($key);
        session()->put('auth.password_confirmed_at', time());
        $this->redirectIntended(route('dashboard', absolute: false));
    }

    public function render()
    {
        return view('livewire.auth.confirm-password');
    }
}
