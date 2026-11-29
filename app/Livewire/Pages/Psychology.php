<?php

namespace App\Livewire\Pages;

use App\Livewire\Concerns\WithPeriodFilters;
use App\Models\Trade;
use App\Services\Analytics\PsychologyAnalytics;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Psychology journal overview: results by emotion, confidence, plan
 * adherence and mistakes, recent lessons and trades still to review.
 */
#[Layout('components.layouts.app')]
#[Title('Psychology')]
class Psychology extends Component
{
    use WithPeriodFilters;

    public function render(PsychologyAnalytics $analytics)
    {
        $report = $analytics->report(Auth::user(), $this->periodFilters());
        $ids = $report['trade_ids'];

        $recent = fn () => Trade::query()->whereIn('id', $ids)->with('tradingAccount')->latest('closed_at')->limit(6);

        return view('livewire.pages.psychology', [
            'report' => $report,
            'cur' => $report['currency'],
            'currencies' => $report['currencies'],
            'accounts' => $this->accountOptions(),
            'lessons' => $recent()->where(fn ($q) => $q->whereNotNull('lessons_learned')->orWhereNotNull('mistakes'))->get(),
            'toReview' => $recent()
                ->whereNull('emotion')->whereNull('emotion_after')->whereNull('confidence')->whereNull('followed_plan')->whereNull('mistake_tags')
                ->get(),
        ]);
    }
}
