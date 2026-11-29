<?php

namespace App\Livewire\Forms;

use App\Models\TradingStrategy;
use Closure;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Form;

class StrategyForm extends Form
{
    public const TIMEFRAMES = ['M1', 'M5', 'M15', 'M30', 'H1', 'H4', 'D1', 'W1', 'MN'];

    public ?TradingStrategy $strategy = null;

    public string $name = '';

    public string $description = '';

    public string $timeframe = '';

    public string $symbols = '';

    public string $entry_rules = '';

    public string $exit_rules = '';

    public string $risk_rules = '';

    public bool $is_active = true;

    public function setStrategy(TradingStrategy $strategy): void
    {
        $this->strategy = $strategy;
        $this->name = $strategy->name;
        $this->description = (string) $strategy->description;
        $this->timeframe = (string) $strategy->timeframe;
        $this->symbols = implode(', ', $strategy->symbols ?? []);
        $this->entry_rules = (string) $strategy->entry_rules;
        $this->exit_rules = (string) $strategy->exit_rules;
        $this->risk_rules = (string) $strategy->risk_rules;
        $this->is_active = $strategy->is_active;
    }

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', $this->uniqueName()],
            'description' => ['nullable', 'string', 'max:2000'],
            'timeframe' => ['nullable', Rule::in(self::TIMEFRAMES)],
            'symbols' => ['nullable', 'string', 'max:500'],
            'entry_rules' => ['nullable', 'string', 'max:5000'],
            'exit_rules' => ['nullable', 'string', 'max:5000'],
            'risk_rules' => ['nullable', 'string', 'max:5000'],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        $data = $this->validate();
        unset($data['strategy']);

        $data['name'] = trim($data['name']);
        $data['timeframe'] = $data['timeframe'] ?: null;
        $data['symbols'] = collect(explode(',', (string) $data['symbols']))
            ->map(fn ($s) => strtoupper(trim($s)))
            ->filter(fn ($s) => preg_match('/^[A-Z0-9._#\-]{1,30}$/', $s))
            ->unique()->take(30)->values()->all() ?: null;
        foreach (['description', 'entry_rules', 'exit_rules', 'risk_rules'] as $field) {
            $data[$field] = trim((string) $data[$field]) ?: null;
        }

        return $data;
    }

    /**
     * Names are unique per user, including deleted strategies (their trades
     * still reference them).
     */
    private function uniqueName(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            $existing = TradingStrategy::query()->ownedBy(Auth::user())->withTrashed()
                ->where('name', trim((string) $value))
                ->when($this->strategy, fn ($q) => $q->whereKeyNot($this->strategy->getKey()))
                ->first();

            if ($existing?->trashed()) {
                $fail('A deleted strategy has this name. Restore it from the deleted list instead.');
            } elseif ($existing) {
                $fail('You already have a strategy with this name.');
            }
        };
    }
}
