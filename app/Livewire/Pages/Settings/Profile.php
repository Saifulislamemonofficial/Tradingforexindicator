<?php

namespace App\Livewire\Pages\Settings;

use App\Livewire\Actions\Logout;
use App\Services\ActivityLogger;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Profile')]
class Profile extends Component
{
    public const CURRENCIES = ['USD', 'EUR', 'GBP', 'JPY', 'AUD', 'CAD', 'CHF', 'BDT', 'INR'];

    public string $name = '';

    public string $email = '';

    public string $timezone = 'UTC';

    public string $base_currency = 'USD';

    public string $delete_password = '';

    public bool $product_emails = true;

    public function mount(): void
    {
        $user = Auth::user();
        $this->fill($user->only(['name', 'email', 'timezone', 'base_currency']));
        $this->product_emails = (bool) ($user->product_emails ?? true);
    }

    public function updateProfile(ActivityLogger $logger): void
    {
        $user = Auth::user();
        $this->email = Str::lower(trim($this->email));

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'timezone' => ['required', 'timezone:all'],
            'base_currency' => ['required', Rule::in(self::CURRENCIES)],
        ]);

        $user->fill($validated);
        $changed = array_keys($user->getDirty());

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        if ($changed !== []) {
            $logger->log('profile.updated', $user, $user, ['fields' => $changed]);
        }

        if (in_array('email', $changed, true)) {
            $user->sendEmailVerificationNotification();
            $this->redirect(route('verification.notice', absolute: false), navigate: true);

            return;
        }

        $this->dispatch('profile-saved');
    }

    public function updatedProductEmails(ActivityLogger $logger): void
    {
        $user = Auth::user();
        $user->forceFill(['product_emails' => $this->product_emails])->save();
        $logger->log('profile.email_preferences', $user, $user, ['product_emails' => $this->product_emails]);
    }

    public function deleteAccount(Logout $logout): void
    {
        $this->validate(['delete_password' => ['required', 'string', 'current_password']]);

        $user = Auth::user();

        // All tenant data is removed by ON DELETE CASCADE foreign keys.
        // Screenshot files are removed from storage explicitly.
        DB::transaction(function () use ($user, $logout) {
            $logout();
            $user->delete();
        });

        Storage::disk('local')->deleteDirectory('users/'.$user->id);

        $this->redirect('/', navigate: true);
    }

    public function render()
    {
        return view('livewire.pages.settings.profile', [
            'timezones' => timezone_identifiers_list(),
            'currencies' => self::CURRENCIES,
        ]);
    }
}
