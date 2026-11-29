<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SupportTicket extends Model
{
    use BelongsToUser, HasPublicId;

    public const CATEGORIES = ['billing' => 'Billing and plans', 'sync' => 'MT5 sync and imports', 'account' => 'My account', 'bug' => 'Something is broken', 'other' => 'Other'];

    public const PRIORITIES = ['low' => 'Low', 'normal' => 'Normal', 'high' => 'High'];

    public const STATUSES = ['open' => 'Waiting for support', 'answered' => 'Answered', 'closed' => 'Closed'];

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'last_reply_at' => 'datetime',
            'first_response_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function messages(): HasMany
    {
        return $this->hasMany(SupportMessage::class)->orderBy('id');
    }

    public function isClosed(): bool
    {
        return $this->status === 'closed';
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst($this->status);
    }

    public function badge(): string
    {
        return match ($this->status) {
            'open' => 'amber', 'answered' => 'brand', default => 'slate',
        };
    }
}
