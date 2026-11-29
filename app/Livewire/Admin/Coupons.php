<?php

namespace App\Livewire\Admin;

use App\Enums\BillingCycle;
use App\Livewire\Admin\Concerns\RequiresAdmin;
use App\Models\Coupon;
use App\Models\Plan;
use App\Services\ActivityLogger;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Create, edit and pause coupon codes. Redemption counts come from real
 * payment requests (reserved while pending, redeemed when approved).
 */
#[Layout('components.layouts.app')]
#[Title('Coupons')]
class Coupons extends Component
{
    use RequiresAdmin;

    #[Locked]
    public ?int $editing = null;

    public bool $showForm = false;

    public string $code = '';

    public string $description = '';

    public string $type = 'percent';

    public string $value = '';

    public string $currency = '';

    /** @var list<string> */
    public array $plans = [];

    /** @var list<string> */
    public array $cycles = [];

    public string $max_redemptions = '';

    public string $max_per_user = '1';

    public string $starts_at = '';

    public string $expires_at = '';

    public bool $is_active = true;

    public function create(): void
    {
        $this->resetForm();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $c = Coupon::query()->findOrFail($id);
        $this->resetValidation();
        $this->editing = $c->id;
        $this->code = $c->code;
        $this->description = (string) $c->description;
        $this->type = $c->type;
        $this->value = (string) $c->value;
        $this->currency = (string) $c->currency;
        $this->plans = $c->plans ?? [];
        $this->cycles = $c->billing_cycles ?? [];
        $this->max_redemptions = (string) ($c->max_redemptions ?? '');
        $this->max_per_user = (string) $c->max_per_user;
        $tz = Auth::user()->timezone;
        $this->starts_at = $c->starts_at?->timezone($tz)->format('Y-m-d') ?? '';
        $this->expires_at = $c->expires_at?->timezone($tz)->format('Y-m-d') ?? '';
        $this->is_active = $c->is_active;
        $this->showForm = true;
    }

    public function cancel(): void
    {
        $this->resetForm();
    }

    public function save(ActivityLogger $logger): void
    {
        $this->code = Coupon::normaliseCode($this->code);
        $this->validate([
            'code' => ['required', 'string', 'min:3', 'max:40', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('coupons', 'code')->ignore($this->editing)],
            'description' => ['nullable', 'string', 'max:255'],
            'type' => ['required', Rule::in(array_keys(Coupon::TYPES))],
            'value' => array_merge(['required', 'regex:/^\d{1,8}(\.\d{1,2})?$/'], $this->type === 'percent' ? ['numeric', 'min:1', 'max:99'] : ['numeric', 'min:0.01']),
            'currency' => $this->type === 'fixed' ? ['required', 'string', 'size:3', 'alpha'] : ['nullable'],
            'plans' => ['array'],
            'plans.*' => [Rule::in(Plan::query()->where('slug', '!=', 'free')->pluck('slug')->all())],
            'cycles' => ['array'],
            'cycles.*' => [Rule::enum(BillingCycle::class)],
            'max_redemptions' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'max_per_user' => ['required', 'integer', 'min:1', 'max:100'],
            'starts_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
        ], ['code.regex' => 'Use letters, numbers, - and _ only.', 'value.max' => 'A percent coupon can be at most 99% (use a complimentary plan for free access).']);

        $tz = Auth::user()->timezone;
        $coupon = $this->editing ? Coupon::query()->findOrFail($this->editing) : new Coupon;
        $coupon->forceFill([
            'code' => $this->code,
            'description' => trim($this->description) ?: null,
            'type' => $this->type,
            'value' => $this->value,
            'currency' => $this->type === 'fixed' ? strtoupper($this->currency) : null,
            'plans' => $this->plans ?: null,
            'billing_cycles' => $this->cycles ?: null,
            'max_redemptions' => $this->max_redemptions === '' ? null : (int) $this->max_redemptions,
            'max_per_user' => (int) $this->max_per_user,
            'starts_at' => $this->starts_at ? Carbon::parse($this->starts_at, $tz)->startOfDay()->utc() : null,
            'expires_at' => $this->expires_at ? Carbon::parse($this->expires_at, $tz)->endOfDay()->utc() : null,
            'is_active' => $this->is_active,
            'created_by' => $coupon->created_by ?? Auth::id(),
        ])->save();

        $logger->log($this->editing ? 'admin.coupon_updated' : 'admin.coupon_created', Auth::user(), $coupon, ['code' => $coupon->code]);
        session()->flash('status', "Coupon {$coupon->code} saved.");
        $this->resetForm();
    }

    public function toggle(int $id, ActivityLogger $logger): void
    {
        $coupon = Coupon::query()->findOrFail($id);
        $coupon->forceFill(['is_active' => ! $coupon->is_active])->save();
        $logger->log('admin.coupon_toggled', Auth::user(), $coupon, ['active' => $coupon->is_active]);
    }

    private function resetForm(): void
    {
        $this->reset('editing', 'showForm', 'code', 'description', 'type', 'value', 'currency', 'plans', 'cycles', 'max_redemptions', 'max_per_user', 'starts_at', 'expires_at', 'is_active');
        $this->resetValidation();
    }

    public function render()
    {
        return view('livewire.admin.coupons', [
            'coupons' => Coupon::query()
                ->withCount(['redemptions as redeemed_count' => fn ($q) => $q->where('status', 'redeemed'), 'redemptions as reserved_count' => fn ($q) => $q->where('status', 'reserved')])
                ->withSum(['redemptions as discount_total' => fn ($q) => $q->where('status', 'redeemed')], 'discount')
                ->latest()->get(),
            'paidPlans' => Plan::query()->where('slug', '!=', 'free')->orderBy('sort_order')->get(['slug', 'name']),
        ]);
    }
}
