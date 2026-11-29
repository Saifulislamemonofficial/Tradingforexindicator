<?php

namespace App\Livewire\Admin\Subscriptions;

use App\Enums\SubscriptionPlan;
use App\Enums\SubscriptionStatus;
use App\Livewire\Admin\Concerns\RequiresAdmin;
use App\Services\Admin\AdminMetrics;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Every subscription on the platform with status and period filters.
 */
#[Layout('components.layouts.app')]
#[Title('Subscriptions')]
class Index extends Component
{
    use RequiresAdmin, WithPagination;

    #[Url(except: 'active')]
    public string $status = 'active';

    #[Url(except: 'paid')]
    public string $plan = 'paid';

    #[Url(except: '')]
    public string $source = '';

    #[Url(except: false)]
    public bool $expiring = false;

    public function updated(): void
    {
        $this->resetPage();
    }

    public function render()
    {
        $query = AdminMetrics::subscriptions()->with('user:id,name,email');
        if (SubscriptionStatus::tryFrom($this->status)) {
            $query->where('status', $this->status);
        }
        if ($this->plan === 'paid') {
            $query->where('plan', '!=', SubscriptionPlan::Free->value);
        } elseif (SubscriptionPlan::tryFrom($this->plan)) {
            $query->where('plan', $this->plan);
        }
        if (in_array($this->source, ['offline', 'complimentary'], true)) {
            $query->where('provider', $this->source);
        }
        if ($this->expiring) {
            $query->whereBetween('current_period_end', [now(), now()->addDays(7)]);
        }

        return view('livewire.admin.subscriptions.index', [
            'subscriptions' => $query->orderByRaw('current_period_end IS NULL')->orderBy('current_period_end')->orderByDesc('id')->paginate(25),
            'tz' => Auth::user()->timezone,
        ]);
    }
}
