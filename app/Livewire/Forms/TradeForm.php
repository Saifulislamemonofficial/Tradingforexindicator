<?php

namespace App\Livewire\Forms;

use App\Enums\TradeDirection;
use App\Enums\TradeStatus;
use App\Models\Trade;
use App\Models\TradingAccount;
use App\Models\TradingStrategy;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Form;

/**
 * Manual journal trade form. Times are entered in the user's timezone and
 * stored in UTC.
 */
class TradeForm extends Form
{
    private const PRICE = 'regex:/^\d{1,12}(\.\d{1,8})?$/';

    private const MONEY = 'regex:/^-?\d{1,15}(\.\d{1,2})?$/';

    public ?Trade $trade = null;

    public ?int $trading_account_id = null;

    public string $symbol = '';

    public string $direction = 'buy';

    public string $status = 'closed';

    public string $opened_at = '';

    public string $closed_at = '';

    public string $open_price = '';

    public string $close_price = '';

    public string $stop_loss = '';

    public string $take_profit = '';

    public string $volume = '';

    public string $gross_profit = '';

    public string $commission = '';

    public string $swap = '';

    public string $risk_amount = '';

    public string $conversion_rate = '';

    public ?int $trading_strategy_id = null;

    public string $new_strategy = '';

    public string $broker_ticket = '';

    public string $emotion = '';

    public ?int $rating = null;

    public string $tags = '';

    public string $entry_reason = '';

    public string $exit_reason = '';

    public string $mistakes = '';

    public string $lessons_learned = '';

    public string $personal_notes = '';

    public function setTrade(Trade $trade): void
    {
        $tz = Auth::user()->timezone;
        $this->trade = $trade;
        $this->trading_account_id = $trade->trading_account_id;
        $this->symbol = $trade->symbol;
        $this->direction = $trade->direction->value;
        $this->status = $trade->status->value;
        $this->opened_at = $trade->opened_at->timezone($tz)->format('Y-m-d\TH:i');
        $this->closed_at = $trade->closed_at?->timezone($tz)->format('Y-m-d\TH:i') ?? '';
        $this->open_price = self::trim($trade->open_price);
        $this->close_price = self::trim($trade->close_price);
        $this->stop_loss = self::trim($trade->stop_loss);
        $this->take_profit = self::trim($trade->take_profit);
        $this->volume = self::trim($trade->volume);
        $this->gross_profit = ''; // recalculated unless the user overrides it
        $this->commission = (string) $trade->commission;
        $this->swap = (string) $trade->swap;
        $this->risk_amount = (string) ($trade->risk_amount ?? '');
        $this->conversion_rate = self::trim($trade->conversion_rate);
        $this->trading_strategy_id = $trade->trading_strategy_id;
        $this->broker_ticket = $trade->broker_ticket;
        $this->emotion = (string) $trade->emotion;
        $this->rating = $trade->rating;
        $this->tags = implode(', ', $trade->tags ?? []);
        foreach (['entry_reason', 'exit_reason', 'mistakes', 'lessons_learned', 'personal_notes'] as $field) {
            $this->{$field} = (string) $trade->{$field};
        }
    }

    protected function rules(): array
    {
        $closed = $this->status === TradeStatus::Closed->value;

        return [
            'trading_account_id' => ['required', 'integer', $this->ownedAccount()],
            'symbol' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9._#\-]+$/'],
            'direction' => ['required', Rule::enum(TradeDirection::class)],
            'status' => ['required', Rule::enum(TradeStatus::class)],
            'opened_at' => ['required', 'date'],
            'closed_at' => [Rule::requiredIf($closed), 'nullable', 'date', 'after_or_equal:opened_at'],
            'open_price' => ['required', self::PRICE, 'not_regex:/^0+(\.0+)?$/'],
            'close_price' => [Rule::requiredIf($closed), 'nullable', self::PRICE, 'not_regex:/^0+(\.0+)?$/'],
            'stop_loss' => ['nullable', self::PRICE],
            'take_profit' => ['nullable', self::PRICE],
            'volume' => ['required', 'regex:/^\d{1,8}(\.\d{1,4})?$/', 'not_regex:/^0+(\.0+)?$/'],
            'gross_profit' => ['nullable', self::MONEY],
            'commission' => ['nullable', self::MONEY],
            'swap' => ['nullable', self::MONEY],
            'risk_amount' => ['nullable', 'regex:/^\d{1,15}(\.\d{1,2})?$/'],
            'conversion_rate' => ['nullable', 'regex:/^\d{1,10}(\.\d{1,10})?$/'],
            'trading_strategy_id' => ['nullable', 'integer', $this->ownedStrategy()],
            'new_strategy' => ['nullable', 'string', 'max:100'],
            'broker_ticket' => ['nullable', 'string', 'max:64', $this->uniqueTicket()],
            'emotion' => ['nullable', Rule::in(Trade::EMOTIONS)],
            'rating' => ['nullable', 'integer', 'between:1,5'],
            'tags' => ['nullable', 'string', 'max:255'],
            'entry_reason' => ['nullable', 'string', 'max:5000'],
            'exit_reason' => ['nullable', 'string', 'max:5000'],
            'mistakes' => ['nullable', 'string', 'max:5000'],
            'lessons_learned' => ['nullable', 'string', 'max:5000'],
            'personal_notes' => ['nullable', 'string', 'max:10000'],
        ];
    }

    protected function messages(): array
    {
        return [
            '*.regex' => 'Enter a valid number.',
            'open_price.not_regex' => 'Price must be greater than zero.',
            'close_price.not_regex' => 'Price must be greater than zero.',
            'volume.not_regex' => 'Volume must be greater than zero.',
            'volume.regex' => 'Enter the lot size, e.g. 0.10.',
            'closed_at.after_or_equal' => 'Exit time must be after the entry time.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        $data = $this->validate();
        unset($data['trade']);
        $tz = Auth::user()->timezone;

        $data['opened_at'] = CarbonImmutable::parse($data['opened_at'], $tz)->utc();
        $data['closed_at'] = $data['closed_at'] ? CarbonImmutable::parse($data['closed_at'], $tz)->utc() : null;
        $data['tags'] = collect(explode(',', (string) $data['tags']))
            ->map(fn ($t) => trim(mb_strtolower($t)))->filter()->unique()->take(10)->values()->all() ?: null;

        return $data;
    }

    private static function trim(?string $decimal): string
    {
        if ($decimal === null) {
            return '';
        }

        return str_contains($decimal, '.') ? rtrim(rtrim($decimal, '0'), '.') : $decimal;
    }

    private function ownedAccount(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            if (! TradingAccount::query()->ownedBy(Auth::user())->whereKey($value)->exists()) {
                $fail('Choose one of your trading accounts.');
            }
        };
    }

    private function ownedStrategy(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            if ($value && ! TradingStrategy::query()->ownedBy(Auth::user())->whereKey($value)->exists()) {
                $fail('Choose one of your strategies.');
            }
        };
    }

    private function uniqueTicket(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            if (! $value || ! $this->trading_account_id) {
                return;
            }

            $exists = Trade::query()->withTrashed()->ownedBy(Auth::user())
                ->where('trading_account_id', $this->trading_account_id)
                ->where('broker_ticket', $value)
                ->when($this->trade, fn ($q) => $q->whereKeyNot($this->trade->getKey()))
                ->exists();

            if ($exists) {
                $fail('A trade with this ticket already exists on this account.');
            }
        };
    }
}
