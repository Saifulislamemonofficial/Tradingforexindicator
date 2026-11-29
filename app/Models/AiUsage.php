<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;

/**
 * One AI provider call. Only `success` rows count towards the monthly plan
 * limit; `pending` rows are reservations held while a call is running.
 */
class AiUsage extends Model
{
    use BelongsToUser;

    protected $table = 'ai_usage';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['input_tokens' => 'integer', 'output_tokens' => 'integer'];
    }

    public function tenantRelations(): array
    {
        return ['coach_report_id' => CoachReport::class];
    }
}
