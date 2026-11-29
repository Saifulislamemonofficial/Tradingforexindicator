<?php

namespace App\Livewire\Pages\Journal;

use App\Models\Trade;
use App\Services\Trading\TradeJournalService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Trade details')]
class Show extends Component
{
    public Trade $trade;

    public function mount(Trade $trade): void
    {
        $this->authorize('view', $trade);
        $this->trade = $trade->load('tradingAccount.broker', 'strategy', 'screenshots', 'instrument', 'tradingSession');
    }

    public function delete(TradeJournalService $service): void
    {
        $this->authorize('delete', $this->trade);
        $service->delete($this->trade);

        session()->flash('status', 'Trade deleted.');
        $this->redirectRoute('journal.index', navigate: true);
    }

    public function render()
    {
        return view('livewire.pages.journal.show');
    }
}
