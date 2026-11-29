<?php

namespace App\Livewire\Pages\Coach;

use App\Models\CoachReport;
use App\Services\ActivityLogger;
use App\Services\Coach\CoachService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * One coach report. Polls while the report is being generated.
 * Route model binding goes through the tenant scope, so another user's
 * report is a 404.
 */
#[Layout('components.layouts.app')]
class Show extends Component
{
    public CoachReport $report;

    public function mount(CoachReport $report): void
    {
        $this->report = $report;
    }

    public function refreshStatus(): void
    {
        $this->report->refresh();
    }

    public function regenerate(CoachService $coach)
    {
        $user = Auth::user();
        $key = 'coach:'.$user->id;
        $max = (int) config('tradepilot.ai.generations_per_hour', 10);
        if (RateLimiter::tooManyAttempts($key, $max)) {
            session()->flash('error', 'You have generated '.$max.' reports in the last hour. Please try again in '.ceil(RateLimiter::availableIn($key) / 60).' minutes.');

            return null;
        }
        RateLimiter::hit($key, 3600);

        $report = $coach->request($user, $this->report->period_type, CarbonImmutable::parse($this->report->period_start->format('Y-m-d')), $this->report->currency);
        $this->report = $report->refresh();

        return null;
    }

    public function delete(ActivityLogger $activity)
    {
        $activity->log('coach.report_deleted', Auth::user(), null, ['report' => $this->report->public_id]);
        $this->report->delete();
        session()->flash('status', 'Report deleted.');

        return $this->redirectRoute('coach.index', navigate: true);
    }

    public function render(CoachService $coach)
    {
        return view('livewire.pages.coach.show', [
            'allowance' => $coach->allowance(Auth::user()),
        ])->title($this->report->title().' · AI Coach');
    }
}
