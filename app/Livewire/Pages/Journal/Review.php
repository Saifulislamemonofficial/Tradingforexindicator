<?php

namespace App\Livewire\Pages\Journal;

use App\Enums\TradingMistake;
use App\Livewire\Forms\TradeJournalForm;
use App\Models\Trade;
use App\Models\TradingStrategy;
use App\Services\Trading\TradeJournalService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Psychology and journal review of one trade. Works for every trade source;
 * execution data is shown read-only.
 */
#[Layout('components.layouts.app')]
#[Title('Trade review')]
class Review extends Component
{
    public TradeJournalForm $form;

    public function mount(Trade $trade): void
    {
        $this->authorize('update', $trade);
        $this->form->setTrade($trade);
    }

    public function save(TradeJournalService $service): void
    {
        $trade = $this->form->trade;
        $this->authorize('update', $trade);

        $service->saveJournal(Auth::user(), $trade, $this->form->payload());

        session()->flash('status', "{$trade->symbol} journal saved.");
        $this->redirectRoute('journal.show', $trade, navigate: true);
    }

    public function render()
    {
        $trade = $this->form->trade->loadMissing('tradingAccount.broker');

        return view('livewire.pages.journal.review', [
            'trade' => $trade,
            'strategies' => self::strategyOptions($trade->trading_strategy_id),
            'emotions' => Trade::EMOTIONS,
            'mistakeOptions' => TradingMistake::options(),
        ]);
    }

    /**
     * Active strategies plus the trade's current one, even if archived.
     */
    public static function strategyOptions(?int $currentId)
    {
        return TradingStrategy::query()
            ->where(fn ($q) => $q->where('is_active', true)->when($currentId, fn ($q) => $q->orWhere('id', $currentId)))
            ->orderBy('name')->get(['id', 'name', 'is_active']);
    }
}
