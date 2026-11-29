<?php

namespace App\Livewire\Admin;

use App\Livewire\Admin\Concerns\RequiresAdmin;
use App\Services\ActivityLogger;
use App\Services\PlatformSettings;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Platform settings: registration, support contact, announcement banner and
 * the offline payment methods customers see on the payment page.
 */
#[Layout('components.layouts.app')]
#[Title('Platform settings')]
class Settings extends Component
{
    use RequiresAdmin;

    public bool $registration_open = true;

    public string $support_email = '';

    public string $announcement = '';

    public bool $payments_enabled = true;

    public string $payment_instructions = '';

    /** @var list<array{key: string, name: string, account: ?string, instructions: ?string, enabled: bool}> */
    public array $methods = [];

    public function mount(PlatformSettings $settings): void
    {
        $this->registration_open = (bool) $settings->get('registration_open');
        $this->support_email = (string) $settings->get('support_email');
        $this->announcement = (string) $settings->get('announcement');
        $this->payments_enabled = (bool) $settings->get('payments_enabled');
        $this->payment_instructions = (string) $settings->get('payment_instructions');
        $this->methods = array_map(fn ($m) => [
            'key' => (string) $m['key'],
            'name' => (string) $m['name'],
            'account' => (string) ($m['account'] ?? ''),
            'instructions' => (string) ($m['instructions'] ?? ''),
            'enabled' => (bool) ($m['enabled'] ?? false),
        ], (array) $settings->get('payment_methods'));
    }

    public function save(PlatformSettings $settings, ActivityLogger $logger): void
    {
        $this->validate([
            'registration_open' => ['boolean'],
            'support_email' => ['nullable', 'email', 'max:255'],
            'announcement' => ['nullable', 'string', 'max:300'],
            'payments_enabled' => ['boolean'],
            'payment_instructions' => ['nullable', 'string', 'max:1000'],
            'methods' => ['array', 'size:'.count(PlatformSettings::defaults()['payment_methods'])],
            'methods.*.name' => ['required', 'string', 'max:40'],
            'methods.*.account' => ['nullable', 'string', 'max:200', 'required_if_accepted:methods.*.enabled'],
            'methods.*.instructions' => ['nullable', 'string', 'max:500'],
            'methods.*.enabled' => ['boolean'],
        ], ['methods.*.account.required_if_accepted' => 'Enter the number or account details before enabling this method.'], [
            'methods.*.name' => 'name', 'methods.*.account' => 'account details',
        ]);

        // Keys come from the defaults, never from the browser.
        $keys = array_column(PlatformSettings::defaults()['payment_methods'], 'key');
        $methods = array_map(fn ($m, $i) => [
            'key' => $keys[$i],
            'name' => trim($m['name']),
            'account' => trim((string) $m['account']) ?: null,
            'instructions' => trim((string) $m['instructions']) ?: null,
            'enabled' => (bool) $m['enabled'],
        ], array_values($this->methods), array_keys(array_values($this->methods)));

        $settings->set('registration_open', $this->registration_open);
        $settings->set('support_email', trim($this->support_email) ?: null);
        $settings->set('announcement', trim($this->announcement) ?: null);
        $settings->set('payments_enabled', $this->payments_enabled);
        $settings->set('payment_instructions', trim($this->payment_instructions) ?: null);
        $settings->set('payment_methods', $methods);

        $logger->log('admin.settings_updated', Auth::user(), null, [
            'registration_open' => $this->registration_open,
            'payments_enabled' => $this->payments_enabled,
            'methods_enabled' => array_column(array_filter($methods, fn ($m) => $m['enabled']), 'key'),
        ]);
        session()->flash('status', 'Settings saved.');
    }

    public function render()
    {
        return view('livewire.admin.settings');
    }
}
