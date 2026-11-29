<?php

namespace App\Livewire\Admin;

use App\Livewire\Admin\Concerns\RequiresAdmin;
use App\Models\User;
use App\Services\Admin\AdminMetrics;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Admin overview: users, paying customers, MRR, revenue, payments waiting
 * for verification and plans ending soon.
 */
#[Layout('components.layouts.app')]
#[Title('Admin overview')]
class Dashboard extends Component
{
    use RequiresAdmin;

    public function render(AdminMetrics $metrics)
    {
        $tz = Auth::user()->timezone;
        $now = CarbonImmutable::now($tz);
        $monthStart = $now->startOfMonth();

        return view('livewire.admin.dashboard', [
            'users' => $metrics->users(),
            'plans' => $metrics->planDistribution(),
            'mrr' => $metrics->mrr(),
            'paying' => $metrics->payingCustomers(),
            'thisMonth' => $metrics->revenue($monthStart->utc(), $now->utc()->addSecond()),
            'lastMonth' => $metrics->revenue($monthStart->subMonth()->utc(), $monthStart->utc()),
            'pending' => $metrics->pendingPayments(),
            'expiring' => $metrics->expiringSoon(),
            'monthly' => $metrics->monthlyRevenue($tz),
            'recentPayments' => AdminMetrics::paymentRequests()->with('user:id,name,email')->latest()->limit(6)->get(),
            'recentUsers' => User::query()->latest()->limit(6)->get(['id', 'name', 'email', 'created_at', 'suspended_at']),
            'tz' => $tz,
        ]);
    }
}
