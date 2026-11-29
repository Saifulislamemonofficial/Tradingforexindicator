<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Notifications that must be sent at most once (unique type + dedupe key).
 */
class EmailLog extends Model
{
    protected $table = 'email_log';

    public $timestamps = false;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }

    /**
     * Claims the (type, key) slot. Returns false when it was already sent.
     */
    public static function claim(int $userId, string $type, string $key): bool
    {
        return static::query()->insertOrIgnore([
            'user_id' => $userId, 'type' => $type, 'dedupe_key' => $key, 'sent_at' => now(),
        ]) === 1;
    }
}
