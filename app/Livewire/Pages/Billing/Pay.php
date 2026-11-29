<?php

namespace App\Livewire\Pages\Billing;

use App\Enums\BillingCycle;
use App\Models\Plan;
use App\Services\Billing\Providers\OfflinePaymentProvider;
use App\Services\PlatformSettings;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Offline payment form: shows how to pay for the chosen plan, then records
 * the transaction reference as a pending request for an admin to verify.
 */
#[Layout('components.layouts.app')]
#[Title('Pay for your plan')]
class Pay extends Component
{
    use WithFileUploads;

    #[Locked]
    public string $planSlug = '';

    #[Url(except: 'monthly')]
    public string $cycle = 'monthly';

    public string $method = '';

    public string $reference = '';

    public string $sender = '';

    public string $paid_on = '';

    public string $note = '';

    public $proof = null;

    public function mount(string $plan, OfflinePaymentProvider $offline): void
    {
        $model = Plan::query()->where('slug', $plan)->where('is_active', true)->first();
        abort_if($model === null || $model->isFree(), 404);
        abort_unless($offline->isAvailable(), 404);
        $this->planSlug = $model->slug;
        $this->cycle = BillingCycle::tryFrom($this->cycle)?->value ?? 'monthly';
        $this->paid_on = now()->timezone(Auth::user()->timezone)->toDateString();
        $this->method = (string) (app(PlatformSettings::class)->paymentMethods()[0]['key'] ?? '');
    }

    public function submit(OfflinePaymentProvider $offline, PlatformSettings $settings): void
    {
        $methods = array_column($settings->paymentMethods(), 'key');
        $today = now()->timezone(Auth::user()->timezone)->toDateString();
        $validated = $this->validate([
            'cycle' => ['required', Rule::enum(BillingCycle::class)],
            'method' => ['required', Rule::in($methods)],
            'reference' => ['required', 'string', 'min:4', 'max:100', 'regex:/^[A-Za-z0-9\-_\/\. ]+$/'],
            'sender' => ['nullable', 'string', 'max:100'],
            'paid_on' => ['required', 'date', 'before_or_equal:'.$today, 'after:'.now()->subDays(60)->toDateString()],
            'note' => ['nullable', 'string', 'max:500'],
            'proof' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:'.config('tradepilot.billing.proof_max_kb')],
        ], [
            'reference.regex' => 'Use only letters, numbers, spaces and - _ / .',
            'paid_on.before_or_equal' => 'The payment date cannot be in the future.',
            'paid_on.after' => 'Payments older than 60 days cannot be submitted here. Please contact support.',
        ], ['reference' => 'transaction ID', 'paid_on' => 'payment date']);

        $key = 'payment-submit|'.Auth::id();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            throw ValidationException::withMessages(['reference' => 'Too many attempts. Please try again later.']);
        }
        RateLimiter::hit($key, 3600);

        $offline->submit(
            Auth::user(),
            Plan::query()->where('slug', $this->planSlug)->firstOrFail(),
            BillingCycle::from($validated['cycle']),
            $validated,
            $this->proof,
        );

        session()->flash('status', 'Thanks! Your payment was submitted. We will verify it and activate your plan; you will see the invoice on this page.');
        $this->redirectRoute('billing.index', navigate: true);
    }

    public function render(PlatformSettings $settings)
    {
        $plan = Plan::query()->where('slug', $this->planSlug)->firstOrFail();
        $cycle = BillingCycle::tryFrom($this->cycle) ?? BillingCycle::Monthly;
        $methods = $settings->paymentMethods();

        return view('livewire.pages.billing.pay', [
            'plan' => $plan,
            'cycleEnum' => $cycle,
            'amount' => $plan->price($cycle),
            'methods' => $methods,
            'selected' => collect($methods)->firstWhere('key', $this->method),
            'instructions' => $settings->get('payment_instructions'),
        ]);
    }
}
