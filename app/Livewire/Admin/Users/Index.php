<?php

namespace App\Livewire\Admin\Users;

use App\Livewire\Admin\Concerns\RequiresAdmin;
use App\Models\Scopes\OwnedByAuthenticatedUserScope;
use App\Models\User;
use App\Services\Admin\AdminMetrics;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * All users with their current plan. Admins see account data, not trades.
 */
#[Layout('components.layouts.app')]
#[Title('Users')]
class Index extends Component
{
    use RequiresAdmin, WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $plan = '';

    #[Url(except: '')]
    public string $state = '';

    public function updated(string $property): void
    {
        $this->resetPage();
    }

    public function render()
    {
        $query = User::query()
            ->withCount(['tradingAccounts' => fn ($q) => $q->withoutGlobalScope(OwnedByAuthenticatedUserScope::class)]);

        if (($term = trim($this->search)) !== '') {
            $query->where(fn ($q) => $q->where('email', 'like', "%{$term}%")->orWhere('name', 'like', "%{$term}%"));
        }
        if ($this->plan !== '') {
            $paid = fn (string $op, string $plan) => AdminMetrics::subscriptions()
                ->whereIn('id', AdminMetrics::currentSubscriptionIds())->where('plan', $op, $plan)->select('user_id');
            $this->plan === 'free'
                ? $query->whereNotIn('id', $paid('!=', 'free'))
                : $query->whereIn('id', $paid('=', $this->plan));
        }
        match ($this->state) {
            'suspended' => $query->whereNotNull('suspended_at'),
            'admin' => $query->where('is_admin', true),
            'unverified' => $query->whereNull('email_verified_at'),
            default => null,
        };

        $users = $query->latest()->paginate(25);

        return view('livewire.admin.users.index', [
            'users' => $users,
            'subs' => AdminMetrics::currentSubscriptions($users->pluck('id')->all()),
            'tz' => Auth::user()->timezone,
        ]);
    }
}
