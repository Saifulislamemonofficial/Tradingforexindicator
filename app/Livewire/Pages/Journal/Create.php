<?php

namespace App\Livewire\Pages\Journal;

use App\Livewire\Forms\TradeForm;
use App\Models\Trade;
use App\Models\TradingAccount;
use App\Services\Trading\TradeJournalService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Add trade')]
class Create extends Component
{
    use ManagesTradeForm;

    public TradeForm $form;

    public function mount(): void
    {
        $this->authorize('create', Trade::class);
        $this->form->trading_account_id = TradingAccount::query()->where('is_active', true)->orderBy('name')->value('id');
        $this->form->opened_at = now(Auth::user()->timezone)->subHour()->format('Y-m-d\TH:i');
        $this->form->closed_at = now(Auth::user()->timezone)->format('Y-m-d\TH:i');
    }

    public function save(TradeJournalService $service): void
    {
        $this->authorize('create', Trade::class);
        $this->validate($this->screenshotRules());

        $trade = $service->save(Auth::user(), $this->form->payload(), null, $this->screenshots);

        session()->flash('status', "{$trade->symbol} trade saved.");
        $this->redirectRoute('journal.show', $trade, navigate: true);
    }

    public function render()
    {
        return view('livewire.pages.journal.form', $this->formData() + ['editing' => false, 'existingScreenshots' => collect()]);
    }
}
