<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A coupon used on a payment request: reserved while the payment waits for
 * review, redeemed when it is approved, released if it is rejected/canceled.
 */
class CouponRedemption extends Model
{
    use BelongsToUser;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['discount' => 'decimal:2'];
    }

    public function tenantRelations(): array
    {
        return ['payment_request_id' => PaymentRequest::class];
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }
}
