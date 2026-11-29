<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Feature request / feedback on the shared board. Visible to every signed-in
 * user (author shown by first name only); only the author's own items can be
 * edited, and only admins change the status.
 */
class FeedbackItem extends Model
{
    use HasPublicId;

    public const TYPES = ['feature' => 'Feature request', 'improvement' => 'Improvement', 'bug' => 'Bug report'];

    public const STATUSES = ['open' => 'Under review', 'planned' => 'Planned', 'in_progress' => 'In progress', 'done' => 'Done', 'declined' => 'Not planned'];

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['votes_count' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function votes(): HasMany
    {
        return $this->hasMany(FeedbackVote::class);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst($this->status);
    }

    public function badge(): string
    {
        return match ($this->status) {
            'planned' => 'brand', 'in_progress' => 'amber', 'done' => 'profit', 'declined' => 'loss', default => 'slate',
        };
    }
}
