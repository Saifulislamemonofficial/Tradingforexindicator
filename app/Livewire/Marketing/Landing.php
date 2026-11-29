<?php

namespace App\Livewire\Marketing;

use App\Models\Plan;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Public landing page. Describes real features only: no testimonials,
 * user counts or performance claims that the product cannot back up.
 */
#[Layout('components.layouts.marketing')]
class Landing extends Component
{
    public function render()
    {
        return view('livewire.marketing.landing', [
            'plans' => Plan::query()->where('is_active', true)->orderBy('sort_order')->get(),
        ])->title(config('tradepilot.name').': trading journal, risk analytics and AI coach');
    }
}
