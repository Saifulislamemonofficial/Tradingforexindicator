<?php

namespace App\Livewire\Forms;

use App\Enums\AccountType;
use App\Enums\ConnectorType;
use App\Enums\Platform;
use App\Models\Broker;
use App\Models\TradingAccount;
use App\Services\Brokers\ConnectorRegistry;
use Closure;
use Illuminate\Validation\Rule;
use Livewire\Form;

/**
 * Trading account form. Deliberately has NO password field: broker
 * credentials never enter TradePilot.
 */
class TradingAccountForm extends Form
{
    public ?TradingAccount $account = null;

    public ?int $broker_id = null;

    public string $platform = 'mt5';

    public string $connector = 'mt5';

    public string $bridge_type = 'python';

    public string $name = '';

    public string $account_number = '';

    public string $server = '';

    public string $currency = 'USD';

    public string $account_type = 'live';

    public ?string $leverage = null;

    public string $initial_balance = '';

    public string $current_balance = '';

    public string $current_equity = '';

    public bool $is_active = true;

    public function setAccount(TradingAccount $account): void
    {
        $this->account = $account;
        $this->broker_id = $account->broker_id;
        $this->platform = $account->platform->value;
        $this->connector = $account->connector->value;
        $this->bridge_type = $account->bridge_type ?? 'python';
        $this->name = $account->name;
        $this->account_number = $account->account_number;
        $this->server = (string) $account->server;
        $this->currency = $account->currency;
        $this->account_type = $account->account_type->value;
        $this->leverage = $account->leverage !== null ? (string) $account->leverage : null;
        $this->initial_balance = (string) $account->initial_balance;
        $this->current_balance = (string) $account->current_balance;
        $this->current_equity = (string) $account->current_equity;
        $this->is_active = $account->is_active;
    }

    protected function rules(): array
    {
        $money = 'regex:/^-?\d{1,15}(\.\d{1,2})?$/';

        return [
            'broker_id' => ['required', 'integer', Rule::exists('brokers', 'id')->where('is_active', true)],
            'platform' => ['required', Rule::enum(Platform::class)],
            'connector' => ['required', Rule::enum(ConnectorType::class), $this->connectorIsAvailable()],
            'bridge_type' => ['nullable', Rule::in(array_keys(config('tradepilot.mt5_bridge.types')))],
            'name' => ['required', 'string', 'max:100'],
            'account_number' => ['required', 'string', 'regex:/^[A-Za-z0-9._-]{3,50}$/', $this->accountIsUnique()],
            'server' => [Rule::requiredIf($this->connector === ConnectorType::Mt5->value), 'nullable', 'string', 'max:100'],
            'currency' => ['required', Rule::in(config('tradepilot.currencies'))],
            'account_type' => ['required', Rule::enum(AccountType::class)],
            'leverage' => ['nullable', 'integer', 'min:1', 'max:5000'],
            'initial_balance' => ['required', 'regex:/^\d{1,15}(\.\d{1,2})?$/'],
            'current_balance' => ['nullable', $money],
            'current_equity' => ['nullable', $money],
            'is_active' => ['boolean'],
        ];
    }

    protected function messages(): array
    {
        return [
            'account_number.regex' => 'Use 3–50 letters, numbers, dots, dashes or underscores.',
            'initial_balance.regex' => 'Enter a positive amount with up to 2 decimals.',
            'current_balance.regex' => 'Enter an amount with up to 2 decimals.',
            'current_equity.regex' => 'Enter an amount with up to 2 decimals.',
            'server.required' => 'The MT5 server name is required for the MT5 bridge (e.g. Exness-MT5Real8).',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        $data = $this->validate();
        unset($data['account']);

        $data['leverage'] = $data['leverage'] !== null && $data['leverage'] !== '' ? (int) $data['leverage'] : null;
        $data['bridge_type'] = $data['connector'] === ConnectorType::Mt5->value ? $data['bridge_type'] : null;
        $data['currency'] = strtoupper($data['currency']);

        return $data;
    }

    private function connectorIsAvailable(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            $broker = Broker::find($this->broker_id);
            $platform = Platform::tryFrom($this->platform);
            $type = ConnectorType::tryFrom((string) $value);

            if (! $broker || ! $platform || ! $type) {
                return;
            }

            $available = array_map(fn ($c) => $c->type(), app(ConnectorRegistry::class)->availableFor($broker, $platform));
            if (! in_array($type, $available, true)) {
                $fail("{$type->label()} is not available for {$broker->name} on {$platform->label()}.");
            }
        };
    }

    private function accountIsUnique(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            $exists = TradingAccount::query()
                ->where('broker_id', $this->broker_id)
                ->where('account_number', $value)
                ->where('server', (string) $this->server)
                ->when($this->account, fn ($q) => $q->whereKeyNot($this->account->getKey()))
                ->exists();

            if ($exists) {
                $fail('You have already added this account.');
            }
        };
    }
}
