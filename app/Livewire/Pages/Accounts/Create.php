<?php

namespace App\Livewire\Pages\Accounts;

use App\Livewire\Forms\TradingAccountForm;
use App\Models\Broker;
use App\Models\TradingAccount;
use App\Services\TradingAccountService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Add trading account')]
class Create extends Component
{
    use ManagesAccountForm;

    public TradingAccountForm $form;

    public function mount(): void
    {
        $this->authorize('create', TradingAccount::class);
        $this->form->broker_id = Broker::query()->active()->value('id');
        $this->form->currency = Auth::user()->base_currency ?? 'USD';
    }

    public function save(TradingAccountService $service): void
    {
        $this->authorize('create', TradingAccount::class);

        $account = $service->create(Auth::user(), $this->form->payload());

        session()->flash('status', "{$account->name} was added.");
        $this->redirectRoute('accounts.index', navigate: true);
    }

    public function render()
    {
        return view('livewire.pages.accounts.form', $this->formData() + ['editing' => false]);
    }
}
