<?php

namespace App\Models;

use App\Enums\BillingCycle;
use App\Enums\InvoiceStatus;
use App\Enums\SubscriptionPlan;
use App\Models\Concerns\BelongsToUser;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Billing history entry. Created only when a payment has been confirmed
 * (an admin approved an offline payment, or a verified provider event).
 * Not mass assignable: SubscriptionManager writes every field explicitly.
 */
class Invoice extends Model
{
    use BelongsToUser, HasPublicId;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'status' => InvoiceStatus::class,
            'plan' => SubscriptionPlan::class,
            'billing_cycle' => BillingCycle::class,
            'subtotal' => 'decimal:2',
            'discount' => 'decimal:2',
            'tax' => 'decimal:2',
            'total' => 'decimal:2',
            'period_start' => 'datetime',
            'period_end' => 'datetime',
            'paid_at' => 'datetime',
            'refunded_at' => 'datetime',
        ];
    }

    public function tenantRelations(): array
    {
        return ['subscription_id' => Subscription::class];
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function paymentRequest(): HasOne
    {
        return $this->hasOne(PaymentRequest::class);
    }
}
