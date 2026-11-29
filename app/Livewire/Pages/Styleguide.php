<?php

namespace App\Livewire\Pages;

use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Internal UI component reference. Registered only in local/testing
 * environments (see routes/web.php). Charts here use clearly labelled
 * SAMPLE series purely to preview the Chart.js theme; they are never shown
 * to customers and never mixed with account data.
 */
#[Layout('components.layouts.app')]
#[Title('UI Styleguide')]
class Styleguide extends Component
{
    public function render()
    {
        return view('livewire.pages.styleguide', [
            'sampleLabels' => ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'],
        ]);
    }
}
