<?php

namespace App\Livewire\Admin;

use App\Livewire\Admin\Concerns\RequiresAdmin;
use App\Models\ReferralCommission;
use App\Models\Scopes\OwnedByAuthenticatedUserScope;
use App\Models\User;
use App\Services\Growth\ReferralService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Affiliate commissions: approve after the hold period, void (e.g. refunded
 * payment), and record payouts made by hand.
 */
#[Layout('components.layouts.app')]
#[Title('Referrals')]
class Referrals extends Component
{
    use RequiresAdmin, WithPagination;

    #[Url(except: 'pending')]
    public string $status = 'pending';

    #[Locked]
    public ?int $payReferrer = null;

    #[Locked]
    public string $payCurrency = '';

    public string $payoutReference = '';

    #[Locked]
    public ?int $voiding = null;

    public string $voidNote = '';

    private function commissions()
    {
        return ReferralCommission::query()->withoutGlobalScope(OwnedByAuthenticatedUserScope::class);
    }

    public function approve(int $id, ReferralService $referrals): void
    {
        $referrals->approve($this->commissions()->findOrFail($id), Auth::user());
        session()->flash('status', 'Commission approved.');
    }

    public function startVoid(int $id): void
    {
        $this->voiding = $id;
        $this->voidNote = '';
    }

    public function confirmVoid(ReferralService $referrals): void
    {
        $this->validate(['voidNote' => ['required', 'string', 'max:255']], [], ['voidNote' => 'reason']);
        $referrals->void($this->commissions()->findOrFail((int) $this->voiding), Auth::user(), $this->voidNote);
        $this->reset('voiding', 'voidNote');
        session()->flash('status', 'Commission voided.');
    }

    public function startPayout(int $referrerId, string $currency): void
    {
        $this->payReferrer = $referrerId;
        $this->payCurrency = $currency;
        $this->payoutReference = '';
    }

    public function confirmPayout(ReferralService $referrals): void
    {
        $this->validate(['payoutReference' => ['required', 'string', 'max:100']], [], ['payoutReference' => 'payout reference']);
        $rows = $referrals->markPaid(User::query()->findOrFail((int) $this->payReferrer), $this->payCurrency, Auth::user(), trim($this->payoutReference));
        $this->reset('payReferrer', 'payCurrency', 'payoutReference');
        session()->flash('status', $rows->count().' commission(s) marked as paid.');
    }

    public function cancelDialogs(): void
    {
        $this->reset('payReferrer', 'payCurrency', 'payoutReference', 'voiding', 'voidNote');
    }

    public function render()
    {
        $payable = $this->commissions()->where('status', 'approved')
            ->selectRaw('user_id, currency, COUNT(*) as items, SUM(amount) as total')->groupBy('user_id', 'currency')->get();
        $users = User::query()->whereIn('id', $payable->pluck('user_id'))->get(['id', 'name', 'email'])->keyBy('id');

        return view('livewire.admin.referrals', [
            'rows' => $this->commissions()->with(['user:id,name,email', 'referredUser:id,name,email'])
                ->when($this->status !== 'all', fn ($q) => $q->where('status', $this->status))
                ->latest()->paginate(20),
            'payable' => $payable,
            'users' => $users,
            'counts' => $this->commissions()->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status'),
            'referredUsers' => User::query()->whereNotNull('referred_by')->count(),
        ]);
    }
}
