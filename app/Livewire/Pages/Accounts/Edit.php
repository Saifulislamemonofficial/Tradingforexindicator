<?php

namespace App\Livewire\Pages\Accounts;

use App\Livewire\Forms\TradingAccountForm;
use App\Models\TradingAccount;
use App\Services\TradingAccountService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Edit trading account')]
class Edit extends Component
{
    use ManagesAccountForm;

    public TradingAccountForm $form;

    public function mount(TradingAccount $account): void
    {
        $this->authorize('update', $account);
        $this->form->setAccount($account);
    }

    public function save(TradingAccountService $service): void
    {
        $account = $this->form->account;
        $this->authorize('update', $account);

        $service->update($account, $this->form->payload());

        session()->flash('status', "{$account->name} was updated.");
        $this->redirectRoute('accounts.index', navigate: true);
    }

    public function render()
    {
        return view('livewire.pages.accounts.form', $this->formData() + ['editing' => true]);
    }
}
