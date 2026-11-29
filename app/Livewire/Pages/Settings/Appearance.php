<?php

namespace App\Livewire\Pages\Settings;

use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Appearance settings. The theme preference is stored client-side
 * (localStorage) in Phase 1; it moves to the user profile once
 * authentication exists.
 */
#[Layout('components.layouts.app')]
#[Title('Appearance')]
class Appearance extends Component
{
    /**
     * @return array<int, array{value: string, label: string, icon: string, description: string}>
     */
    public function themes(): array
    {
        return [
            ['value' => 'light', 'label' => 'Light', 'icon' => 'sun', 'description' => 'Bright surfaces for daytime use.'],
            ['value' => 'dark', 'label' => 'Dark', 'icon' => 'moon', 'description' => 'Low-glare surfaces for long sessions.'],
            ['value' => 'system', 'label' => 'System', 'icon' => 'computer-desktop', 'description' => 'Follow your device setting.'],
        ];
    }

    public function render()
    {
        return view('livewire.pages.settings.appearance', ['themes' => $this->themes()]);
    }
}
