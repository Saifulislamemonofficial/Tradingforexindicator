<?php

namespace App\Livewire\Pages\Journal;

use App\Enums\TradeSource;
use App\Livewire\Forms\TradeForm;
use App\Models\Trade;
use App\Models\TradeScreenshot;
use App\Services\Trading\TradeJournalService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Edit trade')]
class Edit extends Component
{
    use ManagesTradeForm;

    public TradeForm $form;

    public function mount(Trade $trade): void
    {
        $this->authorize('update', $trade);
        $this->form->setTrade($trade);

        // Synced and imported trades keep the broker's execution data; only
        // their journal can be edited.
        if ($trade->source !== TradeSource::Manual) {
            $this->redirectRoute('journal.review', $trade, navigate: true);
        }
    }

    public function save(TradeJournalService $service): void
    {
        $trade = $this->form->trade;
        $this->authorize('update', $trade);
        abort_if($trade->source !== TradeSource::Manual, 403);
        $this->validate($this->screenshotRules());

        $service->save(Auth::user(), $this->form->payload(), $trade, $this->screenshots);

        session()->flash('status', "{$trade->symbol} trade updated.");
        $this->redirectRoute('journal.show', $trade, navigate: true);
    }

    public function deleteScreenshot(string $publicId): void
    {
        $shot = TradeScreenshot::query()->where('public_id', $publicId)->firstOrFail();
        $this->authorize('delete', $shot);
        $shot->delete();
    }

    public function render()
    {
        return view('livewire.pages.journal.form', $this->formData() + [
            'editing' => true,
            'existingScreenshots' => $this->form->trade->screenshots()->get(),
        ]);
    }
}
