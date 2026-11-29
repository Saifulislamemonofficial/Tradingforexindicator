<?php

namespace Tests\Feature\Growth;

use App\Enums\BillingCycle;
use App\Enums\PaymentRequestStatus;
use App\Livewire\Admin\Coupons;
use App\Livewire\Pages\Billing\Pay;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\PaymentRequest;
use App\Models\Plan;
use App\Services\Billing\SubscriptionManager;
use App\Services\Growth\CouponService;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

class CouponTest extends GrowthTestCase
{
    private function quote(?string $code, string $plan = 'pro', BillingCycle $cycle = BillingCycle::Monthly): array
    {
        return app(CouponService::class)->quote($this->user, Plan::forSlug($plan), $cycle, $code);
    }

    private function assertRejected(?string $code, string $message, string $plan = 'pro', BillingCycle $cycle = BillingCycle::Monthly): void
    {
        try {
            $this->quote($code, $plan, $cycle);
            $this->fail('Coupon should have been rejected.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString($message, $e->errors()['coupon'][0]);
        }
    }

    public function test_percent_and_fixed_discounts_are_exact_and_capped_at_the_price(): void
    {
        $this->assertSame(['list_price' => '19.00', 'discount' => '0.00', 'amount' => '19.00'], array_diff_key($this->quote(null), ['coupon' => 1]));

        $this->coupon(['code' => 'SAVE20']);
        $q = $this->quote(' save 20 ');
        $this->assertSame(['19.00', '3.80', '15.20'], [$q['list_price'], $q['discount'], $q['amount']]);

        $this->coupon(['code' => 'THIRD', 'value' => '33.33']);
        $this->assertSame('6.33', $this->quote('third')['discount']); // 19 * 33.33% = 6.3327 -> 6.33

        $this->coupon(['code' => 'FIVE', 'type' => 'fixed', 'value' => '5.00', 'currency' => 'USD']);
        $this->assertSame('14.00', $this->quote('FIVE')['amount']);

        $this->coupon(['code' => 'HUGE', 'type' => 'fixed', 'value' => '500.00']);
        $this->assertSame('19.00', $this->quote('HUGE')['discount']);
        $this->assertSame('0.00', $this->quote('HUGE')['amount']);
    }

    public function test_invalid_coupons_are_rejected_with_a_reason(): void
    {
        $this->assertRejected('NOPE', 'not valid');
        $this->coupon(['code' => 'OFF', 'is_active' => false]);
        $this->assertRejected('OFF', 'not valid');
        $this->coupon(['code' => 'LATER', 'starts_at' => now()->addDay()]);
        $this->assertRejected('LATER', 'not active yet');
        $this->coupon(['code' => 'OLD', 'expires_at' => now()->subMinute()]);
        $this->assertRejected('OLD', 'expired');
        $this->coupon(['code' => 'PREM', 'plans' => ['premium']]);
        $this->assertRejected('PREM', 'does not apply');
        $this->assertSame('9.80', $this->quote('PREM', 'premium')['discount']);
        $this->coupon(['code' => 'YEAR', 'billing_cycles' => ['yearly']]);
        $this->assertRejected('YEAR', 'does not apply');
        $this->coupon(['code' => 'BDT', 'type' => 'fixed', 'value' => '100.00', 'currency' => 'BDT']);
        $this->assertRejected('BDT', 'does not apply');
    }

    public function test_checkout_with_a_coupon_reserves_it_and_approval_writes_the_discount_on_the_invoice(): void
    {
        $coupon = $this->coupon();
        $this->pay(coupon: 'save20')->assertHasNoErrors()->assertRedirect(route('billing.index'));

        $request = $this->latestRequest($this->user);
        $this->assertSame(['15.20', '19.00', '3.80', $coupon->id], [(string) $request->amount, (string) $request->list_price, (string) $request->discount, $request->coupon_id]);
        $this->assertSame('reserved', CouponRedemption::query()->withoutGlobalScopes()->sole()->status);
        $this->assertSame(PaymentRequestStatus::Pending, $request->status);

        $invoice = app(SubscriptionManager::class)->approve($request, $this->admin);
        $this->assertSame(['19.00', '3.80', '15.20', 'SAVE20'], [(string) $invoice->subtotal, (string) $invoice->discount, (string) $invoice->total, $invoice->coupon_code]);
        $redemption = CouponRedemption::query()->withoutGlobalScopes()->sole();
        $this->assertSame(['redeemed', $invoice->id], [$redemption->status, $redemption->invoice_id]);

        $this->get(route('billing.invoice', $invoice))->assertOk()->assertSee('SAVE20')->assertSee('3.80');
    }

    public function test_rejected_or_canceled_payments_release_the_coupon_for_reuse(): void
    {
        $this->coupon(['max_redemptions' => 1]);
        $this->pay(coupon: 'SAVE20')->assertHasNoErrors();
        $request = $this->latestRequest($this->user);

        $other = $this->customer();
        $this->actingAs($other);
        Livewire::test(Pay::class, ['plan' => 'pro'])->set('couponCode', 'SAVE20')->call('applyCoupon')
            ->assertHasErrors('coupon')->assertSet('appliedCoupon', '');

        app(SubscriptionManager::class)->reject($request, $this->admin, 'Reference not found');
        $this->assertSame('released', CouponRedemption::query()->withoutGlobalScopes()->sole()->status);

        $this->pay($other, 'SAVE20', reference: 'TRX999')->assertHasNoErrors();
        $this->assertSame(2, CouponRedemption::query()->withoutGlobalScopes()->count());
    }

    public function test_a_customer_cannot_use_the_same_coupon_twice(): void
    {
        $this->coupon();
        $this->pay(coupon: 'SAVE20')->assertHasNoErrors();
        app(SubscriptionManager::class)->approve($this->latestRequest($this->user), $this->admin);

        $this->assertRejected('SAVE20', 'already used');
    }

    public function test_a_free_order_cannot_be_submitted(): void
    {
        $this->coupon(['code' => 'ALL', 'type' => 'fixed', 'value' => '19.00']);
        $this->pay(coupon: 'ALL');
        $this->assertSame(0, PaymentRequest::query()->withoutGlobalScopes()->count());
    }

    public function test_only_admins_can_manage_coupons(): void
    {
        $this->actingAs($this->user);
        Livewire::test(Coupons::class)->assertNotFound();

        $this->actingAs($this->admin);
        Livewire::test(Coupons::class)
            ->call('create')
            ->set('code', 'eid 25')->set('type', 'percent')->set('value', '25')
            ->call('save')->assertHasNoErrors();
        $coupon = Coupon::query()->sole();
        $this->assertSame(['EID25', '25.00', true], [$coupon->code, (string) $coupon->value, $coupon->is_active]);

        Livewire::test(Coupons::class)->call('create')->set('code', 'BAD')->set('type', 'percent')->set('value', '150')
            ->call('save')->assertHasErrors('value');

        Livewire::test(Coupons::class)->call('toggle', $coupon->id);
        $this->assertFalse($coupon->fresh()->is_active);
    }
}
