<?php

namespace App\Livewire\Auth;

use App\Models\User;
use App\Services\Growth\ReferralService;
use App\Services\PlatformSettings;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.guest')]
#[Title('Create account')]
class Register extends Component
{
    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    public bool $terms = false;

    public string $timezone = 'UTC';

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
            'terms' => ['accepted'],
            'timezone' => ['required', 'timezone:all'],
        ];
    }

    public function mount(PlatformSettings $settings): void
    {
        abort_unless($settings->registrationOpen(), 403, 'Registration is closed.');
    }

    public function register(PlatformSettings $settings, ReferralService $referrals): void
    {
        abort_unless($settings->registrationOpen(), 403, 'Registration is closed.');

        $key = 'register|'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            throw ValidationException::withMessages(['email' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($key), 'minutes' => 1])]);
        }
        RateLimiter::hit($key, 3600);

        $this->email = Str::lower(trim($this->email));
        $validated = $this->validate();

        $user = DB::transaction(function () use ($validated, $referrals) {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => $validated['password'],
                'timezone' => $validated['timezone'],
            ]);

            $referrals->attach($user, request()->cookie('tp_ref'));

            event(new Registered($user));

            return $user;
        });

        Auth::login($user);
        session()->regenerate();

        $this->redirect(route('verification.notice', absolute: false), navigate: true);
    }

    public function render()
    {
        return view('livewire.auth.register');
    }
}
