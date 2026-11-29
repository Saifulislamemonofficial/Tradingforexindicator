<?php

namespace App\Livewire\Pages\Billing;

use App\Enums\BillingCycle;
use App\Models\Invoice;
use App\Models\PaymentRequest;
use App\Models\Plan;
use App\Models\TradingAccount;
use App\Services\Billing\BillingManager;
use App\Services\Billing\Providers\OfflinePaymentProvider;
use App\Services\Billing\SubscriptionManager;
use App\Services\Coach\CoachService;
use App\Services\PlatformSettings;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Plan & billing: current plan and usage, plan comparison, payments waiting
 * for verification and billing history.
 */
#[Layout('components.layouts.app')]
#[Title('Plan & billing')]
class Index extends Component
{
    #[Url(except: 'monthly')]
    public string $cycle = 'monthly';

    public function cancelPayment(string $publicId, OfflinePaymentProvider $offline): void
    {
        $request = PaymentRequest::query()->where('public_id', $publicId)->firstOrFail();
        $offline->cancel($request, Auth::user());
        session()->flash('status', 'Payment request canceled.');
    }

    public function render(SubscriptionManager $subscriptions, BillingManager $billing, PlatformSettings $settings, CoachService $coach)
    {
        $user = Auth::user();
        $cycle = BillingCycle::tryFrom($this->cycle) ?? BillingCycle::Monthly;
        $provider = $billing->provider();

        return view('livewire.pages.billing.index', [
            'user' => $user,
            'subscription' => $user->subscription,
            'currentPlan' => $subscriptions->currentPlan($user),
            'plans' => Plan::query()->where('is_active', true)->orderBy('sort_order')->get(),
            'cycleEnum' => $cycle,
            'provider' => $provider,
            'usage' => [
                'trading_accounts' => TradingAccount::query()->count(),
                'ai_reviews_per_month' => $coach->usedThisMonth($user),
            ],
            'pending' => PaymentRequest::query()->whereIn('status', ['pending', 'rejected'])->latest()->limit(10)->get(),
            'invoices' => Invoice::query()->latest('paid_at')->limit(50)->get(),
            'supportEmail' => $settings->get('support_email'),
        ]);
    }
}
