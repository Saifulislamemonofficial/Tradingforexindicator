<?php

namespace Tests\Feature\Growth;

use App\Actions\ProvisionNewUser;
use App\Livewire\Pages\Billing\Pay;
use App\Models\Coupon;
use App\Models\PaymentRequest;
use App\Models\User;
use App\Services\PlatformSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Shared setup for the Phase 12 growth tests: a provisioned customer, an
 * admin, an enabled bKash method and helpers for the real payment flow.
 */
abstract class GrowthTestCase extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->user = $this->customer();
        $this->admin = User::factory()->create(['timezone' => 'Asia/Dhaka']);
        $this->admin->forceFill(['is_admin' => true])->save();

        $methods = PlatformSettings::defaults()['payment_methods'];
        $methods[0]['account'] = '01711-111111';
        $methods[0]['enabled'] = true;
        app(PlatformSettings::class)->set('payment_methods', $methods);
    }

    protected function customer(array $attributes = []): User
    {
        $user = User::factory()->create(['timezone' => 'Asia/Dhaka'] + $attributes);
        app(ProvisionNewUser::class)->handle($user);

        return $user;
    }

    protected function coupon(array $attributes = []): Coupon
    {
        $coupon = new Coupon;
        $coupon->forceFill($attributes + [
            'code' => 'SAVE20', 'type' => 'percent', 'value' => '20.00', 'max_per_user' => 1, 'is_active' => true,
        ])->save();

        return $coupon;
    }

    /**
     * Submits a payment through the real checkout component.
     */
    protected function pay(?User $user = null, ?string $coupon = null, string $plan = 'pro', string $cycle = 'monthly', string $reference = 'TRX12345'): Testable
    {
        $user ??= $this->user;
        $this->actingAs($user);
        $test = Livewire::test(Pay::class, ['plan' => $plan])->set('cycle', $cycle);
        if ($coupon !== null) {
            $test->set('couponCode', $coupon)->call('applyCoupon');
        }

        return $test->set('method', 'bkash')
            ->set('reference', $reference)
            ->set('sender', '01811-222222')
            ->set('paid_on', now('Asia/Dhaka')->toDateString())
            ->call('submit');
    }

    protected function latestRequest(User $user): PaymentRequest
    {
        return PaymentRequest::query()->ownedBy($user)->latest('id')->firstOrFail();
    }
}
