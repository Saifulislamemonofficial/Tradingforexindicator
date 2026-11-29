<?php

namespace App\Models;

use App\Enums\BillingCycle;
use App\Enums\PaymentRequestStatus;
use App\Enums\SubscriptionPlan;
use App\Models\Concerns\BelongsToUser;
use App\Models\Concerns\HasPublicId;
use App\Services\PlatformSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An offline payment the customer says they made (bKash, Nagad, bank...).
 * It changes nothing until an admin verifies and approves it.
 */
class PaymentRequest extends Model
{
    use BelongsToUser, HasPublicId;

    protected $fillable = ['plan', 'billing_cycle', 'method', 'reference', 'sender', 'paid_on', 'note'];

    protected function casts(): array
    {
        return [
            'plan' => SubscriptionPlan::class,
            'billing_cycle' => BillingCycle::class,
            'status' => PaymentRequestStatus::class,
            'amount' => 'decimal:2',
            'list_price' => 'decimal:2',
            'discount' => 'decimal:2',
            'paid_on' => 'date',
            'reviewed_at' => 'datetime',
        ];
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function methodLabel(): string
    {
        return app(PlatformSettings::class)->methodName($this->method);
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', PaymentRequestStatus::Pending->value);
    }

    public function isPending(): bool
    {
        return $this->status === PaymentRequestStatus::Pending;
    }

    /**
     * Normalised reference used for duplicate checks: no spaces, upper case.
     */
    public static function normaliseReference(string $reference): string
    {
        return strtoupper(preg_replace('/\s+/', '', trim($reference)));
    }
}
