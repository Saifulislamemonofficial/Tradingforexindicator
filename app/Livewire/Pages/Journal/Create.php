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
        $this->prefillFromPlan();
    }

    /**
     * Prefill from the market analysis planner ("Record in journal"), as an
     * open trade the trader placed themselves. Values are only accepted in
     * the formats the form validates anyway.
     */
    private function prefillFromPlan(): void
    {
        $query = request()->query();
        $price = fn ($key) => is_string($query[$key] ?? null) && preg_match('/^\d{1,12}(\.\d{1,8})?$/', $query[$key]) ? $query[$key] : null;

        if (is_string($query['symbol'] ?? null) && preg_match('/^[A-Za-z0-9._#\-]{1,30}$/', $query['symbol'])) {
            $this->form->symbol = strtoupper($query['symbol']);
            $this->form->status = 'open';
            $this->form->closed_at = '';
            $this->form->opened_at = now(Auth::user()->timezone)->format('Y-m-d\TH:i');
        }
        if (in_array($query['direction'] ?? null, ['buy', 'sell'], true)) {
            $this->form->direction = $query['direction'];
        }
        foreach (['open_price', 'stop_loss', 'take_profit'] as $field) {
            if (($value = $price($field)) !== null) {
                $this->form->{$field} = $value;
            }
        }
        if (is_string($query['volume'] ?? null) && preg_match('/^\d{1,8}(\.\d{1,4})?$/', $query['volume'])) {
            $this->form->volume = $query['volume'];
        }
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
