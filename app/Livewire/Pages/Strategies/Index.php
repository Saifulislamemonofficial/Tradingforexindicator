<?php

namespace App\Livewire\Pages\Strategies;

use App\Livewire\Concerns\WithPeriodFilters;
use App\Models\TradingStrategy;
use App\Services\Analytics\StrategyAnalytics;
use App\Services\Trading\TradingStrategyService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Strategy list with strategy-wise win rate, profit factor, net P/L and
 * average R, plus archive / delete / restore.
 */
#[Layout('components.layouts.app')]
#[Title('Strategies')]
class Index extends Component
{
    use WithPeriodFilters;

    public function toggleActive(string $publicId, TradingStrategyService $service): void
    {
        $strategy = $this->find($publicId);
        $this->authorize('update', $strategy);
        $service->setActive(Auth::user(), $strategy, ! $strategy->is_active);

        session()->flash('status', $strategy->is_active ? "{$strategy->name} is active again." : "{$strategy->name} was archived. It no longer appears when journaling trades.");
    }

    public function delete(string $publicId, TradingStrategyService $service): void
    {
        $strategy = $this->find($publicId);
        $this->authorize('delete', $strategy);
        $service->delete(Auth::user(), $strategy);

        session()->flash('status', "{$strategy->name} was deleted. Its trades keep the strategy for past statistics, and you can restore it below.");
    }

    public function restore(string $publicId, TradingStrategyService $service): void
    {
        $strategy = $this->find($publicId, trashed: true);
        $this->authorize('restore', $strategy);
        $service->restore(Auth::user(), $strategy);

        session()->flash('status', "{$strategy->name} was restored.");
    }

    private function find(string $publicId, bool $trashed = false): TradingStrategy
    {
        return TradingStrategy::query()->when($trashed, fn ($q) => $q->onlyTrashed())->where('public_id', $publicId)->firstOrFail();
    }

    public function render(StrategyAnalytics $analytics)
    {
        $summary = $analytics->summary(Auth::user(), $this->periodFilters());

        return view('livewire.pages.strategies.index', [
            'summary' => $summary,
            'cur' => $summary['currency'],
            'currencies' => $summary['currencies'],
            'accounts' => $this->accountOptions(),
            'deleted' => TradingStrategy::query()->onlyTrashed()->withCount('trades')->orderBy('name')->get(),
        ]);
    }
}
