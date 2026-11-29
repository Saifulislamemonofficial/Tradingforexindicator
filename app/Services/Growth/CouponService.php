<?php

namespace App\Services\Growth;

use App\Enums\BillingCycle;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\Invoice;
use App\Models\PaymentRequest;
use App\Models\Plan;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Validation\ValidationException;

/**
 * Validates coupon codes and tracks their use. A coupon is reserved when a
 * payment request is submitted, redeemed when an admin approves that payment
 * and released when it is rejected or canceled, so limits count correctly.
 */
class CouponService
{
    /**
     * Price breakdown for a plan with an optional coupon code.
     *
     * @return array{coupon: ?Coupon, list_price: string, discount: string, amount: string}
     *
     * @throws ValidationException on an invalid code (key "coupon")
     */
    public function quote(User $user, Plan $plan, BillingCycle $cycle, ?string $code, bool $lock = false): array
    {
        $price = (string) $plan->price($cycle);
        $code = $code === null ? '' : Coupon::normaliseCode($code);
        if ($code === '') {
            return ['coupon' => null, 'list_price' => $price, 'discount' => '0.00', 'amount' => $price];
        }

        $coupon = Coupon::query()->where('code', $code)->when($lock, fn ($q) => $q->lockForUpdate())->first();
        $fail = fn (string $message) => throw ValidationException::withMessages(['coupon' => $message]);

        if (! $coupon || ! $coupon->is_active) {
            $fail('This coupon code is not valid.');
        }
        if ($coupon->starts_at && $coupon->starts_at->isFuture()) {
            $fail('This coupon is not active yet.');
        }
        if ($coupon->expires_at && $coupon->expires_at->isPast()) {
            $fail('This coupon has expired.');
        }
        if (! $coupon->appliesTo($plan, $cycle)) {
            $fail('This coupon does not apply to the '.$plan->name.' plan ('.strtolower($cycle->label()).').');
        }
        if ($coupon->max_redemptions !== null && $coupon->usedCount() >= $coupon->max_redemptions) {
            $fail('This coupon has reached its usage limit.');
        }
        if ($coupon->usedCount($user->getKey()) >= max(1, $coupon->max_per_user)) {
            $fail('You have already used this coupon.');
        }

        $discount = $coupon->discountFor($price);

        return [
            'coupon' => $coupon,
            'list_price' => $price,
            'discount' => $discount,
            'amount' => (string) BigDecimal::of($price)->minus($discount)->toScale(2),
        ];
    }

    public function reserve(Coupon $coupon, PaymentRequest $request, string $discount): void
    {
        $redemption = new CouponRedemption;
        $redemption->forceFill([
            'coupon_id' => $coupon->id,
            'user_id' => $request->user_id,
            'payment_request_id' => $request->id,
            'discount' => $discount,
            'currency' => $request->currency,
            'status' => 'reserved',
        ])->save();
    }

    public function redeem(PaymentRequest $request, Invoice $invoice): void
    {
        CouponRedemption::query()->withoutGlobalScopes()->where('payment_request_id', $request->id)
            ->update(['status' => 'redeemed', 'invoice_id' => $invoice->id, 'updated_at' => now()]);
    }

    public function release(PaymentRequest $request): void
    {
        CouponRedemption::query()->withoutGlobalScopes()->where('payment_request_id', $request->id)
            ->where('status', 'reserved')
            ->update(['status' => 'released', 'updated_at' => now()]);
    }
}
