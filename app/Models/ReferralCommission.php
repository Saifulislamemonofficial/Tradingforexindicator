<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use App\Models\Scopes\OwnedByAuthenticatedUserScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Commission the referrer (user_id) earns from one paid invoice of a user
 * they referred. Created only by ReferralService when an admin approves a
 * verified payment; never from user input.
 */
class ReferralCommission extends Model
{
    use BelongsToUser;

    public const STATUSES = ['pending' => 'On hold', 'approved' => 'Approved', 'paid' => 'Paid', 'void' => 'Void'];

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'invoice_total' => 'decimal:2',
            'rate' => 'decimal:2',
            'amount' => 'decimal:2',
            'available_at' => 'datetime',
            'approved_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function referredUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referred_user_id');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class)->withoutGlobalScope(OwnedByAuthenticatedUserScope::class);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst($this->status);
    }

    public function badge(): string
    {
        return match ($this->status) {
            'paid' => 'profit', 'approved' => 'brand', 'void' => 'loss', default => 'amber',
        };
    }
}
