<?php

namespace App\Services\Coach;

use App\Enums\CoachAiStatus;
use App\Enums\CoachPeriod;
use App\Enums\CoachReportStatus;
use App\Jobs\GenerateCoachReport;
use App\Models\AiUsage;
use App\Models\CoachReport;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Coach\Contracts\CoachModel;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Creates and fills coach reports.
 *
 * 1. Facts are computed from the user's trades (CoachAnalyzer).
 * 2. Rule-based findings are built from the facts (CoachInsights). A report
 *    is always useful at this point, on every plan and without an AI key.
 * 3. If the plan includes AI reviews and the monthly allowance is not used
 *    up, the AI provider writes the narrative. It is checked by
 *    CoachOutputGuard (one retry), otherwise discarded.
 *
 * AI usage is reserved under a row lock on the user before the call, so
 * parallel jobs cannot exceed the plan limit. Only successful calls count.
 */
class CoachService
{
    /** Minutes after which an unfinished usage reservation no longer counts. */
    private const RESERVATION_MINUTES = 15;

    public function __construct(
        private readonly CoachAnalyzer $analyzer,
        private readonly CoachInsights $insights,
        private readonly CoachOutputGuard $guard,
        private readonly CoachModel $model,
        private readonly ActivityLogger $activity,
    ) {}

    public function aiAvailable(): bool
    {
        return $this->model->isConfigured();
    }

    /**
     * @return array{limit: ?int, used: int, remaining: ?int}
     */
    public function allowance(User $user): array
    {
        $limit = $user->planLimit('ai_reviews_per_month');
        $used = $this->usedThisMonth($user);

        return ['limit' => $limit, 'used' => $used, 'remaining' => $limit === null ? null : max(0, $limit - $used)];
    }

    public function usedThisMonth(User $user): int
    {
        $start = CarbonImmutable::now($user->timezone ?: 'UTC')->startOfMonth()->utc();

        return AiUsage::query()->ownedBy($user)
            ->where('created_at', '>=', $start)
            ->where(fn ($q) => $q->where('status', 'success')
                ->orWhere(fn ($q) => $q->where('status', 'pending')->where('created_at', '>=', now()->subMinutes(self::RESERVATION_MINUTES))))
            ->count();
    }

    /**
     * Create (or reset) the report for a period and queue its generation.
     * A report that is already being generated is returned as it is.
     */
    public function request(User $user, CoachPeriod $period, CarbonImmutable $day, string $currency): CoachReport
    {
        $tz = $user->timezone ?: 'UTC';
        $start = $period->start(CarbonImmutable::parse($day->format('Y-m-d'), $tz));

        [$report, $queued] = DB::transaction(function () use ($user, $period, $start, $currency) {
            $report = CoachReport::query()->ownedBy($user)
                ->where('period_type', $period->value)
                ->whereDate('period_start', $start->format('Y-m-d'))
                ->where('currency', $currency)
                ->lockForUpdate()
                ->first();

            if ($report?->isWorking() && $report->updated_at->greaterThan(now()->subMinutes(self::RESERVATION_MINUTES))) {
                return [$report, false];
            }

            $report ??= new CoachReport;
            $report->forceFill([
                'user_id' => $user->id,
                'period_type' => $period,
                'period_start' => $start->format('Y-m-d'),
                'period_end' => $period->end($start)->format('Y-m-d'),
                'currency' => $currency,
                'status' => CoachReportStatus::Pending,
                'ai_status' => CoachAiStatus::None,
                'error' => null,
            ])->save();

            return [$report, true];
        });

        if ($queued) {
            $this->activity->log('coach.report_requested', $user, $report, ['period' => $period->value, 'start' => $start->format('Y-m-d'), 'currency' => $currency]);
            GenerateCoachReport::dispatch($report->id);
        }

        return $report;
    }

    /**
     * Fill a report (called by the queued job).
     */
    public function generate(CoachReport $report): CoachReport
    {
        $user = User::query()->findOrFail($report->user_id);
        $report->forceFill(['status' => CoachReportStatus::Processing])->save();

        try {
            $facts = $this->analyzer->facts($user, $report->period_type, CarbonImmutable::parse($report->period_start->format('Y-m-d')), $report->currency);
            $baseline = $this->insights->build($facts);
        } catch (Throwable $e) {
            Log::error('Coach analysis failed', ['report' => $report->id, 'exception' => $e]);
            $report->forceFill(['status' => CoachReportStatus::Failed, 'error' => 'The analysis could not be completed. Please try again.'])->save();

            return $report;
        }

        $report->forceFill([
            'facts' => $facts,
            'insights' => $baseline,
            'ai_output' => null,
            'provider' => null,
            'model' => null,
            'input_tokens' => null,
            'output_tokens' => null,
        ]);

        $report->ai_status = $this->writeNarrative($user, $report, $facts, $baseline);
        $report->forceFill(['status' => CoachReportStatus::Ready, 'generated_at' => now(), 'error' => null])->save();

        return $report;
    }

    /**
     * @param  array<string, mixed>  $facts
     * @param  array<string, mixed>  $baseline
     */
    private function writeNarrative(User $user, CoachReport $report, array $facts, array $baseline): CoachAiStatus
    {
        if ($facts['summary']['total'] === 0) {
            return CoachAiStatus::NoTrades;
        }
        if (! $this->model->isConfigured()) {
            return CoachAiStatus::NotConfigured;
        }

        $usage = $this->reserve($user, $report);
        if ($usage instanceof CoachAiStatus) {
            return $usage;
        }

        $tokens = [0, 0];
        $modelName = null;
        $correction = null;

        try {
            for ($attempt = 1; $attempt <= 2; $attempt++) {
                $result = $this->model->write($facts, $baseline, $correction);
                $tokens[0] += $result->inputTokens;
                $tokens[1] += $result->outputTokens;
                $modelName = $result->model;

                $check = $this->guard->check($result->output, $facts, $baseline);
                if ($check['ok']) {
                    $report->forceFill([
                        'ai_output' => $check['output'],
                        'provider' => $this->model->key(),
                        'model' => $modelName,
                        'input_tokens' => $tokens[0],
                        'output_tokens' => $tokens[1],
                    ]);
                    $this->finishUsage($usage, 'success', $modelName, $tokens);

                    return CoachAiStatus::Used;
                }
                $correction = $check['problem'];
            }
        } catch (CoachModelException $e) {
            Log::warning('Coach AI provider call failed', ['report' => $report->id, 'reason' => $e->reason, 'message' => $e->getMessage()]);
            $this->finishUsage($usage, 'failed', $modelName, $tokens, $e->reason);

            return CoachAiStatus::Failed;
        } catch (Throwable $e) {
            Log::error('Coach AI step crashed', ['report' => $report->id, 'exception' => $e]);
            $this->finishUsage($usage, 'failed', $modelName, $tokens, 'exception');

            return CoachAiStatus::Failed;
        }

        Log::notice('Coach AI output rejected by the guard', ['report' => $report->id, 'problem' => $correction]);
        $report->forceFill(['provider' => $this->model->key(), 'model' => $modelName, 'input_tokens' => $tokens[0], 'output_tokens' => $tokens[1]]);
        $this->finishUsage($usage, 'rejected', $modelName, $tokens, mb_substr((string) $correction, 0, 500));

        return CoachAiStatus::Rejected;
    }

    private function reserve(User $user, CoachReport $report): AiUsage|CoachAiStatus
    {
        return DB::transaction(function () use ($user, $report) {
            User::query()->whereKey($user->id)->lockForUpdate()->first();

            $limit = $user->planLimit('ai_reviews_per_month');
            if ($limit === 0) {
                return CoachAiStatus::PlanNotIncluded;
            }
            if ($limit !== null && $this->usedThisMonth($user) >= $limit) {
                return CoachAiStatus::LimitReached;
            }

            $usage = new AiUsage;
            $usage->forceFill([
                'user_id' => $user->id,
                'coach_report_id' => $report->id,
                'feature' => 'coach_report',
                'provider' => $this->model->key(),
                'status' => 'pending',
            ])->save();

            return $usage;
        });
    }

    /**
     * @param  array{0: int, 1: int}  $tokens
     */
    private function finishUsage(AiUsage $usage, string $status, ?string $model, array $tokens, ?string $error = null): void
    {
        $usage->forceFill([
            'status' => $status,
            'model' => $model,
            'input_tokens' => $tokens[0],
            'output_tokens' => $tokens[1],
            'error' => $error,
        ])->save();
    }
}
