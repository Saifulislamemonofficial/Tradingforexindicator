<?php

namespace App\Livewire\Pages\Strategies;

use App\Livewire\Forms\StrategyForm;
use App\Models\TradingStrategy;
use App\Services\Trading\TradingStrategyService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('New strategy')]
class Create extends Component
{
    public StrategyForm $form;

    public function mount(): void
    {
        $this->authorize('create', TradingStrategy::class);
    }

    public function save(TradingStrategyService $service): void
    {
        $this->authorize('create', TradingStrategy::class);
        $strategy = $service->save(Auth::user(), $this->form->payload());

        session()->flash('status', "{$strategy->name} was created.");
        $this->redirectRoute('strategies.show', $strategy, navigate: true);
    }

    public function render()
    {
        return view('livewire.pages.strategies.form', ['editing' => false, 'timeframes' => StrategyForm::TIMEFRAMES]);
    }
}
