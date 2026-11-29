<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * Writes the per-user audit trail. Sensitive keys are always stripped from
 * `properties` so passwords or tokens can never end up in the log.
 */
class ActivityLogger
{
    private const REDACTED_KEYS = ['password', 'password_confirmation', 'current_password', 'token', 'remember_token', 'sync_token', 'sync_token_hash'];

    public function __construct(private readonly Request $request) {}

    /**
     * @param  array<string, mixed>  $properties
     */
    public function log(string $event, ?User $user = null, ?Model $subject = null, array $properties = [], ?string $description = null): ActivityLog
    {
        return ActivityLog::query()->withoutGlobalScopes()->create([
            'user_id' => $user?->getKey(),
            'event' => $event,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'description' => $description,
            'properties' => Arr::except($properties, self::REDACTED_KEYS) ?: null,
            'ip_address' => $this->request->ip(),
            'user_agent' => Str::limit((string) $this->request->userAgent(), 250, ''),
        ]);
    }
}
