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
#[Title('Edit strategy')]
class Edit extends Component
{
    public StrategyForm $form;

    public function mount(TradingStrategy $strategy): void
    {
        $this->authorize('update', $strategy);
        $this->form->setStrategy($strategy);
    }

    public function save(TradingStrategyService $service): void
    {
        $strategy = $this->form->strategy;
        $this->authorize('update', $strategy);
        $service->save(Auth::user(), $this->form->payload(), $strategy);

        session()->flash('status', "{$strategy->name} was updated.");
        $this->redirectRoute('strategies.show', $strategy, navigate: true);
    }

    public function render()
    {
        return view('livewire.pages.strategies.form', ['editing' => true, 'timeframes' => StrategyForm::TIMEFRAMES]);
    }
}
