<?php

namespace App\Livewire\Marketing;

use App\Enums\BillingCycle;
use App\Models\Plan;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Public pricing page, built from the plans table (prices, limits and
 * features that admins edit in /admin/plans).
 */
#[Layout('components.layouts.marketing')]
#[Title('Pricing')]
class Pricing extends Component
{
    #[Url(except: 'monthly')]
    public string $cycle = 'monthly';

    public function render()
    {
        return view('livewire.marketing.pricing', [
            'plans' => Plan::query()->where('is_active', true)->orderBy('sort_order')->get(),
            'cycleEnum' => BillingCycle::tryFrom($this->cycle) ?? BillingCycle::Monthly,
        ]);
    }
}
