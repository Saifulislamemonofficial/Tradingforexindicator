<?php

namespace App\Livewire\Pages\Journal;

use App\Enums\TradeDirection;
use App\Enums\TradeStatus;
use App\Enums\TradingMistake;
use App\Models\Instrument;
use App\Models\Trade;
use App\Models\TradeScreenshot;
use App\Models\TradingAccount;
use App\Services\Trading\TradeCalculation;
use App\Services\Trading\TradeCalculator;
use App\Services\Trading\TradeInput;
use Illuminate\Support\Facades\Auth;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Throwable;

/**
 * Shared behaviour of the create/edit trade pages: option lists, screenshot
 * uploads and a live calculation preview.
 */
trait ManagesTradeForm
{
    use WithFileUploads;

    /** @var array<int, TemporaryUploadedFile> */
    public array $screenshots = [];

    protected function screenshotRules(): array
    {
        return [
            'screenshots' => ['array', 'max:5'],
            'screenshots.*' => ['image', 'mimes:png,jpg,jpeg,webp', 'max:'.(TradeScreenshot::MAX_SIZE_BYTES / 1024)],
        ];
    }

    public function updatedScreenshots(): void
    {
        $this->validate($this->screenshotRules());
    }

    public function removeUpload(int $index): void
    {
        unset($this->screenshots[$index]);
        $this->screenshots = array_values($this->screenshots);
    }

    /**
     * Live preview of the calculated values while the user types.
     */
    public function preview(): ?TradeCalculation
    {
        $f = $this->form;
        $account = $f->trading_account_id ? TradingAccount::query()->find($f->trading_account_id) : null;
        $instrument = $f->symbol !== '' ? Instrument::resolveFor(Auth::user(), $f->symbol) : null;

        if (! $account || ! $instrument || ! is_numeric($f->volume) || ! is_numeric($f->open_price)) {
            return null;
        }

        $closed = $f->status === TradeStatus::Closed->value;
        $num = fn (string $v) => is_numeric($v) ? $v : null;

        try {
            return app(TradeCalculator::class)->calculate(new TradeInput(
                direction: TradeDirection::from($f->direction),
                volume: $f->volume,
                entryPrice: $f->open_price,
                exitPrice: $closed ? $num($f->close_price) : null,
                stopLoss: $num($f->stop_loss),
                takeProfit: $num($f->take_profit),
                commission: $closed ? ($num($f->commission) ?? '0') : '0',
                swap: $closed ? ($num($f->swap) ?? '0') : '0',
                conversionRate: $num($f->conversion_rate),
                grossProfitOverride: $closed ? $num($f->gross_profit) : null,
                riskAmountOverride: $num($f->risk_amount),
            ), $instrument, $account->currency);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function formData(): array
    {
        $user = Auth::user();
        $account = $this->form->trading_account_id ? TradingAccount::query()->with('broker')->find($this->form->trading_account_id) : null;
        $instrument = $this->form->symbol !== '' ? Instrument::resolveFor($user, $this->form->symbol) : null;

        return [
            'accounts' => TradingAccount::query()->with('broker')->orderBy('name')->get(),
            'strategies' => Review::strategyOptions($this->form->trading_strategy_id),
            'instruments' => Instrument::effectiveFor($user),
            'emotions' => Trade::EMOTIONS,
            'mistakeOptions' => TradingMistake::options(),
            'account' => $account,
            'instrument' => $instrument,
            'preview' => $this->preview(),
            'needsConversion' => $account && $instrument
                && $instrument->quote_currency !== $account->currency
                && $instrument->base_currency !== $account->currency,
        ];
    }
}
