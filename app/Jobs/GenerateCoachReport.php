<?php

namespace App\Jobs;

use App\Enums\CoachReportStatus;
use App\Models\CoachReport;
use App\Models\Scopes\OwnedByAuthenticatedUserScope;
use App\Services\Coach\CoachService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Generates one coach report in the background. Not retried automatically:
 * the user can regenerate, and a retry could spend another AI review.
 */
class GenerateCoachReport implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(public readonly int $reportId) {}

    public function handle(CoachService $coach): void
    {
        $report = $this->report();
        if ($report && $report->status !== CoachReportStatus::Ready) {
            $coach->generate($report);
        }
    }

    public function failed(?Throwable $e): void
    {
        $this->report()?->forceFill([
            'status' => CoachReportStatus::Failed,
            'error' => 'The report could not be generated. Please try again.',
        ])->save();
    }

    private function report(): ?CoachReport
    {
        return CoachReport::query()->withoutGlobalScope(OwnedByAuthenticatedUserScope::class)->find($this->reportId);
    }
}
