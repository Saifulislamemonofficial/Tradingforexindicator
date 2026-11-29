<?php

namespace App\Livewire\Forms;

use App\Livewire\Forms\Concerns\HasJournalFields;
use App\Models\Trade;
use Livewire\Form;

/**
 * Journal-only form: strategy, psychology, reasons, mistakes, lessons and
 * notes. Execution data (prices, volume, P&L) is never part of it, so it is
 * safe for trades synced from MT5 or imported from CSV.
 */
class TradeJournalForm extends Form
{
    use HasJournalFields;

    public ?Trade $trade = null;

    public function setTrade(Trade $trade): void
    {
        $this->trade = $trade;
        $this->fillJournalFields($trade);
    }

    protected function rules(): array
    {
        return $this->journalRules();
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        $data = $this->validate();
        unset($data['trade']);

        return $this->normaliseJournal($data);
    }
}
