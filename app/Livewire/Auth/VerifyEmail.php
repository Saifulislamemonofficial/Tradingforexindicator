<?php

namespace App\Livewire\Auth;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.guest')]
#[Title('Verify email')]
class VerifyEmail extends Component
{
    public bool $resent = false;

    public function mount()
    {
        if (Auth::user()->hasVerifiedEmail()) {
            return $this->redirect(route('dashboard', absolute: false), navigate: true);
        }
    }

    public function resend(): void
    {
        $user = Auth::user();

        if ($user->hasVerifiedEmail()) {
            $this->redirect(route('dashboard', absolute: false), navigate: true);

            return;
        }

        $key = 'verify-resend|'.$user->getKey();
        if (RateLimiter::tooManyAttempts($key, 6)) {
            $this->addError('resend', 'Too many requests. Please wait a minute.');

            return;
        }
        RateLimiter::hit($key, 60);

        $user->sendEmailVerificationNotification();
        $this->resent = true;
    }

    public function render()
    {
        return view('livewire.auth.verify-email');
    }
}
