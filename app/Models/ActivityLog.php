<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

/**
 * Append-only audit trail. Rows can be created but never updated.
 * user_id may be null (e.g. a failed login for an unknown email).
 */
class ActivityLog extends Model
{
    use BelongsToUser;

    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'event', 'subject_type', 'subject_id', 'description', 'properties', 'ip_address', 'user_agent'];

    protected function casts(): array
    {
        return ['properties' => 'array', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Activity logs are append-only.'));
    }

    public function requiresOwner(): bool
    {
        return false;
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
