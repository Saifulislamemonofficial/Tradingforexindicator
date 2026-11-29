<?php

namespace App\Livewire\Pages\Instruments;

use App\Enums\AssetClass;
use App\Models\Instrument;
use App\Services\ActivityLogger;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Instrument specifications. Users see global defaults and can save their
 * own override for any symbol (e.g. their broker's index contract size).
 * Only administrators edit global defaults.
 */
#[Layout('components.layouts.app')]
#[Title('Instruments')]
class Index extends Component
{
    public string $assetClass = '';

    public bool $editing = false;

    public ?int $editingId = null;

    public string $symbol = '';

    public string $name = '';

    public string $asset_class = 'forex';

    public string $base_currency = '';

    public string $quote_currency = 'USD';

    public string $contract_size = '';

    public string $pip_size = '';

    public string $price_digits = '5';

    public function edit(int $id): void
    {
        $instrument = Instrument::query()->visibleTo(Auth::user())->findOrFail($id);
        $this->fill([
            'editing' => true,
            // Editing a global row creates the user's own override (admins edit the global row).
            'editingId' => ($instrument->user_id === Auth::id() || ($instrument->isGlobal() && Auth::user()->is_admin)) ? $instrument->id : null,
            'symbol' => $instrument->symbol,
            'name' => $instrument->name,
            'asset_class' => $instrument->asset_class->value,
            'base_currency' => (string) $instrument->base_currency,
            'quote_currency' => $instrument->quote_currency,
            'contract_size' => rtrim(rtrim((string) $instrument->contract_size, '0'), '.'),
            'pip_size' => rtrim(rtrim((string) $instrument->pip_size, '0'), '.'),
            'price_digits' => (string) $instrument->price_digits,
        ]);
    }

    public function create(): void
    {
        $this->resetForm();
        $this->editing = true;
    }

    public function cancel(): void
    {
        $this->resetForm();
    }

    public function save(ActivityLogger $logger): void
    {
        $this->symbol = strtoupper(trim($this->symbol));
        $data = $this->validate([
            'symbol' => ['required', 'string', 'max:30', 'regex:/^[A-Z0-9]+$/'],
            'name' => ['required', 'string', 'max:100'],
            'asset_class' => ['required', Rule::enum(AssetClass::class)],
            'base_currency' => ['nullable', 'string', 'regex:/^[A-Za-z]{3,4}$/'],
            'quote_currency' => ['required', 'string', 'regex:/^[A-Za-z]{3,4}$/'],
            'contract_size' => ['required', 'regex:/^\d{1,15}(\.\d{1,4})?$/', 'not_regex:/^0+(\.0+)?$/'],
            'pip_size' => ['required', 'regex:/^\d{1,9}(\.\d{1,10})?$/', 'not_regex:/^0+(\.0+)?$/'],
            'price_digits' => ['required', 'integer', 'between:0,8'],
        ], ['*.regex' => 'Invalid value.', '*.not_regex' => 'Must be greater than zero.']);

        $instrument = $this->editingId
            ? Instrument::query()->findOrFail($this->editingId)
            : (Instrument::query()->where('user_id', Auth::id())->where('symbol', $data['symbol'])->first() ?? new Instrument);

        abort_unless($instrument->user_id === Auth::id() || ($instrument->isGlobal() && $instrument->exists && Auth::user()->is_admin) || ! $instrument->exists, 403);

        if (! $instrument->exists) {
            $instrument->user_id = Auth::id();
        }
        $instrument->fill($data + ['is_active' => true])->save();

        $logger->log('instrument.saved', Auth::user(), $instrument, ['symbol' => $instrument->symbol]);
        session()->flash('status', "{$instrument->symbol} specification saved.");
        $this->resetForm();
    }

    public function resetToDefault(int $id): void
    {
        $instrument = Instrument::query()->where('user_id', Auth::id())->findOrFail($id);
        $instrument->delete();
        session()->flash('status', "{$instrument->symbol} now uses the default specification.");
    }

    private function resetForm(): void
    {
        $this->reset('editing', 'editingId', 'symbol', 'name', 'asset_class', 'base_currency', 'quote_currency', 'contract_size', 'pip_size', 'price_digits');
        $this->resetValidation();
    }

    public function render()
    {
        $instruments = Instrument::effectiveFor(Auth::user())
            ->when($this->assetClass !== '', fn ($c) => $c->filter(fn ($i) => $i->asset_class->value === $this->assetClass));

        return view('livewire.pages.instruments.index', [
            'instruments' => $instruments,
            'assetClasses' => AssetClass::cases(),
        ]);
    }
}
