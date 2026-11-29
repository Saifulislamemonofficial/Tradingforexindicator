<?php

namespace App\Livewire\Admin\Users;

use App\Livewire\Admin\Concerns\RequiresAdmin;
use App\Models\Plan;
use App\Models\Scopes\OwnedByAuthenticatedUserScope;
use App\Models\Trade;
use App\Models\TradingAccount;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Admin\AdminMetrics;
use App\Services\Billing\SubscriptionManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * One user's account, plan history, payments and invoices, with
 * suspend/restore and complimentary plan actions. Trade contents are not
 * shown: admins only see counts.
 */
#[Layout('components.layouts.app')]
#[Title('User')]
class Show extends Component
{
    use RequiresAdmin;

    #[Locked]
    public int $userId;

    public string $suspensionReason = '';

    public string $grantPlan = 'pro';

    public string $grantUntil = '';

    public string $grantNote = '';

    public function mount(User $user): void
    {
        $this->userId = $user->id;
        $this->grantUntil = now()->addMonth()->toDateString();
    }

    private function user(): User
    {
        return User::query()->findOrFail($this->userId);
    }

    public function suspend(ActivityLogger $logger): void
    {
        $user = $this->user();
        abort_if($user->is(Auth::user()) || $user->is_admin, 403, 'Admins cannot be suspended here.');
        $this->validate(['suspensionReason' => ['required', 'string', 'min:5', 'max:255']], [], ['suspensionReason' => 'reason']);
        $user->forceFill(['suspended_at' => now(), 'suspension_reason' => $this->suspensionReason])->save();
        // End remembered and database sessions so the suspension applies now.
        $user->forceFill(['remember_token' => null])->save();
        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
        }
        $logger->log('admin.user_suspended', Auth::user(), $user, ['user_id' => $user->id, 'reason' => $this->suspensionReason]);
        $this->reset('suspensionReason');
        session()->flash('status', 'User suspended and signed out.');
    }

    public function restore(ActivityLogger $logger): void
    {
        $user = $this->user();
        $user->forceFill(['suspended_at' => null, 'suspension_reason' => null])->save();
        $logger->log('admin.user_restored', Auth::user(), $user, ['user_id' => $user->id]);
        session()->flash('status', 'User restored.');
    }

    public function grant(SubscriptionManager $manager): void
    {
        $this->validate([
            'grantPlan' => ['required', Rule::in(Plan::query()->where('slug', '!=', 'free')->pluck('slug')->all())],
            'grantUntil' => ['required', 'date', 'after:today', 'before:'.now()->addYears(5)->toDateString()],
            'grantNote' => ['required', 'string', 'min:3', 'max:255'],
        ], [], ['grantUntil' => 'end date', 'grantNote' => 'reason']);

        $manager->grantComplimentary(
            $this->user(),
            Plan::forSlug($this->grantPlan),
            Carbon::parse($this->grantUntil, Auth::user()->timezone)->endOfDay(),
            Auth::user(),
            $this->grantNote,
        );
        $this->reset('grantNote');
        session()->flash('status', 'Complimentary plan granted. It does not create an invoice or count as revenue.');
    }

    public function endSubscription(int $subscriptionId, SubscriptionManager $manager): void
    {
        $subscription = AdminMetrics::subscriptions()->where('user_id', $this->userId)->findOrFail($subscriptionId);
        abort_if($subscription->plan->value === 'free', 422);
        $manager->end($subscription, Auth::user());
        session()->flash('status', 'Subscription ended. The user is on Free now.');
    }

    public function render()
    {
        $user = $this->user();
        $noScope = fn ($q) => $q->withoutGlobalScope(OwnedByAuthenticatedUserScope::class);

        return view('livewire.admin.users.show', [
            'user' => $user,
            'current' => AdminMetrics::currentSubscriptions([$user->id])->get($user->id),
            'subscriptions' => AdminMetrics::subscriptions()->where('user_id', $user->id)->with('grantedBy:id,name')->latest('id')->get(),
            'invoices' => AdminMetrics::invoices()->where('user_id', $user->id)->latest('paid_at')->get(),
            'payments' => AdminMetrics::paymentRequests()->where('user_id', $user->id)->latest()->limit(20)->get(),
            'accounts' => $noScope(TradingAccount::query())->where('user_id', $user->id)->count(),
            'trades' => $noScope(Trade::query())->where('user_id', $user->id)->count(),
            'plans' => Plan::query()->where('slug', '!=', 'free')->orderBy('sort_order')->get(),
            'tz' => Auth::user()->timezone,
            'isSelf' => $user->is(Auth::user()),
        ])->title($user->name);
    }
}
