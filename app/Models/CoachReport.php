<?php

namespace App\Models;

use App\Enums\CoachAiStatus;
use App\Enums\CoachPeriod;
use App\Enums\CoachReportStatus;
use App\Models\Concerns\BelongsToUser;
use App\Models\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * An AI coach report for one period and account currency. `facts` holds the
 * numbers computed from the user's trades; `insights` the rule-based findings
 * and suggestions; `ai_output` the validated AI narrative (optional).
 * Written only by the coach services, never mass assigned from input.
 */
class CoachReport extends Model
{
    use BelongsToUser, HasPublicId;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'period_type' => CoachPeriod::class,
            'period_start' => 'immutable_date',
            'period_end' => 'immutable_date',
            'status' => CoachReportStatus::class,
            'ai_status' => CoachAiStatus::class,
            'facts' => 'array',
            'insights' => 'array',
            'ai_output' => 'array',
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'generated_at' => 'datetime',
        ];
    }

    public function title(): string
    {
        return $this->period_type->title(CarbonImmutable::parse($this->period_start->format('Y-m-d')));
    }

    public function isWorking(): bool
    {
        return $this->status->isWorking();
    }
}
