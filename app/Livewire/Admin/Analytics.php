<?php

namespace App\Livewire\Admin;

use App\Livewire\Admin\Concerns\RequiresAdmin;
use App\Services\Admin\BusinessAnalytics;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Business analytics')]
class Analytics extends Component
{
    use RequiresAdmin;

    #[Url(except: 6)]
    public int $months = 6;

    public function render(BusinessAnalytics $analytics)
    {
        $months = in_array($this->months, [3, 6, 12], true) ? $this->months : 6;

        return view('livewire.admin.analytics', [
            'r' => $analytics->report(Auth::user()->timezone ?: 'UTC', $months),
        ]);
    }
}
