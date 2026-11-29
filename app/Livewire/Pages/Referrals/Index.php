<?php

namespace App\Livewire\Pages\Referrals;

use App\Models\ReferralCommission;
use App\Models\User;
use App\Services\Growth\ReferralService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Refer & earn: the user's link, sign-ups, and commissions from paid
 * invoices of the people they referred.
 */
#[Layout('components.layouts.app')]
#[Title('Refer & earn')]
class Index extends Component
{
    use WithPagination;

    public function render(ReferralService $referrals)
    {
        $user = Auth::user();
        $enabled = $referrals->enabled();
        $code = $enabled ? $user->ensureReferralCode() : null;
        $referred = User::query()->where('referred_by', $user->id);

        return view('livewire.pages.referrals.index', [
            'enabled' => $enabled,
            'link' => $code ? route('referral.link', $code) : null,
            'signups' => (clone $referred)->count(),
            'paying' => ReferralCommission::query()->distinct()->count('referred_user_id'),
            'totals' => $referrals->totals($user),
            'commissions' => ReferralCommission::query()->with('referredUser:id,name')->latest()->paginate(15),
            'rate' => rtrim(rtrim((string) config('tradepilot.referrals.rate'), '0'), '.'),
            'months' => (int) config('tradepilot.referrals.months'),
            'holdDays' => (int) config('tradepilot.referrals.hold_days'),
            'minPayout' => (string) config('tradepilot.referrals.min_payout'),
        ]);
    }
}
