<?php

namespace App\Livewire\Admin;

use App\Livewire\Admin\Concerns\RequiresAdmin;
use App\Models\Plan;
use App\Services\ActivityLogger;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Edit plan prices, limits and the features shown on the pricing cards.
 * Changes apply to new payments; running subscriptions keep the price they
 * were paid at, but limits apply to everyone on the plan immediately.
 */
#[Layout('components.layouts.app')]
#[Title('Plans')]
class Plans extends Component
{
    use RequiresAdmin;

    #[Locked]
    public ?int $editing = null;

    public string $name = '';

    public string $description = '';

    public string $price_monthly = '0.00';

    public string $price_yearly = '0.00';

    public string $currency = 'USD';

    /** @var array<string, string> */
    public array $limits = [];

    /** @var array<string, bool> */
    public array $unlimited = [];

    public string $features = '';

    public bool $is_active = true;

    public function edit(int $id): void
    {
        $plan = Plan::query()->findOrFail($id);
        $this->editing = $plan->id;
        $this->name = $plan->name;
        $this->description = (string) $plan->description;
        $this->price_monthly = (string) $plan->price_monthly;
        $this->price_yearly = (string) $plan->price_yearly;
        $this->currency = $plan->currency;
        $this->features = implode("\n", $plan->features ?? []);
        $this->is_active = $plan->is_active;
        foreach (array_keys(config('tradepilot.plan_limits')) as $key) {
            $limit = $plan->limit($key);
            $this->unlimited[$key] = $limit === null;
            $this->limits[$key] = $limit === null ? '' : (string) $limit;
        }
        $this->resetValidation();
    }

    public function cancel(): void
    {
        $this->reset('editing');
    }

    public function save(ActivityLogger $logger): void
    {
        $plan = Plan::query()->findOrFail((int) $this->editing);
        $money = ['required', 'regex:/^\d{1,8}(\.\d{1,2})?$/'];
        $rules = [
            'name' => ['required', 'string', 'max:50'],
            'description' => ['nullable', 'string', 'max:255'],
            'price_monthly' => $money,
            'price_yearly' => $money,
            'currency' => ['required', 'string', 'size:3', 'alpha'],
            'features' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['boolean'],
        ];
        foreach (array_keys(config('tradepilot.plan_limits')) as $key) {
            $rules["limits.{$key}"] = empty($this->unlimited[$key]) ? ['required', 'integer', 'min:0', 'max:100000'] : ['nullable'];
        }
        $this->validate($rules, ['price_monthly.regex' => 'Use a number with up to 2 decimals.', 'price_yearly.regex' => 'Use a number with up to 2 decimals.'], [
            'limits.trading_accounts' => 'trading accounts', 'limits.screenshots_per_trade' => 'screenshots per trade', 'limits.ai_reviews_per_month' => 'AI reviews',
        ]);

        if ($plan->isFree() && (! BigDecimal::of($this->price_monthly)->isZero() || ! BigDecimal::of($this->price_yearly)->isZero())) {
            $this->addError('price_monthly', 'The Free plan must cost 0.');

            return;
        }
        if ($plan->isFree() && ! $this->is_active) {
            $this->addError('is_active', 'The Free plan cannot be turned off.');

            return;
        }
        if (! $plan->isFree() && ! BigDecimal::of($this->price_monthly)->isPositive()) {
            $this->addError('price_monthly', 'Paid plans need a price above 0.');

            return;
        }

        $limits = [];
        foreach (array_keys(config('tradepilot.plan_limits')) as $key) {
            $limits[$key] = empty($this->unlimited[$key]) ? (int) $this->limits[$key] : null;
        }
        $before = $plan->only(['name', 'price_monthly', 'price_yearly', 'currency', 'limits', 'is_active']);

        DB::transaction(function () use ($plan, $limits) {
            $plan->fill([
                'name' => trim($this->name),
                'description' => trim($this->description) ?: null,
                'price_monthly' => $this->price_monthly,
                'price_yearly' => $this->price_yearly,
                'currency' => strtoupper($this->currency),
                'limits' => $limits,
                'features' => array_values(array_filter(array_map('trim', preg_split('/\R/', $this->features)))),
                'is_active' => $plan->isFree() ? true : $this->is_active,
            ])->save();
        });

        $logger->log('admin.plan_updated', Auth::user(), $plan, ['plan' => $plan->slug, 'before' => $before, 'after' => $plan->only(['name', 'price_monthly', 'price_yearly', 'currency', 'limits', 'is_active'])]);
        $this->reset('editing');
        session()->flash('status', "{$plan->name} plan saved.");
    }

    public function render()
    {
        return view('livewire.admin.plans', [
            'plans' => Plan::query()->orderBy('sort_order')->get(),
            'limitLabels' => config('tradepilot.plan_limits'),
        ]);
    }
}
