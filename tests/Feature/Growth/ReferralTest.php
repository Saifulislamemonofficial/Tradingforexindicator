<?php

namespace Tests\Feature\Growth;

use App\Livewire\Admin\Referrals as AdminReferrals;
use App\Livewire\Auth\Register;
use App\Livewire\Pages\Referrals\Index as ReferralsPage;
use App\Models\Invoice;
use App\Models\ReferralCommission;
use App\Models\User;
use App\Notifications\CommissionEarned;
use App\Services\Billing\SubscriptionManager;
use App\Services\Growth\ReferralService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/**
 * Commissions exist only for real, admin-approved payments of referred users.
 */
class ReferralTest extends GrowthTestCase
{
    private User $referrer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->referrer = $this->customer();
        $this->referrer->ensureReferralCode();
    }

    private function referred(): User
    {
        $user = $this->customer();
        app(ReferralService::class)->attach($user, $this->referrer->referral_code);

        return $user->fresh();
    }

    private function approvePaymentOf(User $user, string $plan = 'pro', string $cycle = 'monthly'): Invoice
    {
        $this->pay($user, plan: $plan, cycle: $cycle, reference: 'TRX'.$user->id.$plan.$cycle)->assertHasNoErrors();

        return app(SubscriptionManager::class)->approve($this->latestRequest($user), $this->admin);
    }

    public function test_referral_link_sets_a_cookie_only_for_real_codes(): void
    {
        $this->get('/r/'.strtolower($this->referrer->referral_code))->assertRedirect(route('home'))
            ->assertCookie('tp_ref', $this->referrer->referral_code);
        $this->get('/r/NOTACODE')->assertRedirect(route('home'))->assertCookieMissing('tp_ref');
    }

    public function test_registering_with_the_cookie_links_the_new_user_to_the_referrer(): void
    {
        Livewire::withCookie('tp_ref', $this->referrer->referral_code)->test(Register::class)
            ->set('name', 'New Trader')->set('email', 'new@example.com')
            ->set('password', 'CorrectHorse-77')->set('password_confirmation', 'CorrectHorse-77')
            ->set('timezone', 'Asia/Dhaka')->set('terms', true)
            ->call('register')->assertHasNoErrors();

        $user = User::query()->where('email', 'new@example.com')->sole();
        $this->assertSame($this->referrer->id, $user->referred_by);
        $this->assertNotNull($user->referred_at);
    }

    public function test_self_referral_and_suspended_referrers_are_ignored(): void
    {
        app(ReferralService::class)->attach($this->referrer, $this->referrer->referral_code);
        $this->assertNull($this->referrer->fresh()->referred_by);

        $this->referrer->forceFill(['suspended_at' => now()])->save();
        $user = $this->customer();
        app(ReferralService::class)->attach($user, $this->referrer->referral_code);
        $this->assertNull($user->fresh()->referred_by);
    }

    public function test_signup_alone_earns_nothing_and_a_pending_payment_earns_nothing(): void
    {
        $user = $this->referred();
        $this->pay($user)->assertHasNoErrors();

        $this->assertSame(0, ReferralCommission::query()->withoutGlobalScopes()->count());
    }

    public function test_an_approved_payment_creates_one_held_commission_at_the_configured_rate(): void
    {
        Notification::fake();
        $user = $this->referred();
        $invoice = $this->approvePaymentOf($user, 'pro', 'yearly'); // 190.00

        $c = ReferralCommission::query()->withoutGlobalScopes()->sole();
        $this->assertSame(
            [$this->referrer->id, $user->id, $invoice->id, '190.00', '20.00', '38.00', 'pending'],
            [$c->user_id, $c->referred_user_id, $c->invoice_id, (string) $c->invoice_total, (string) $c->rate, (string) $c->amount, $c->status],
        );
        $this->assertTrue($c->available_at->between(now()->addDays(14)->subMinute(), now()->addDays(14)->addMinute()));
        Notification::assertSentTo($this->referrer, CommissionEarned::class);
    }

    public function test_commission_is_rounded_half_up_on_the_discounted_total(): void
    {
        config(['tradepilot.referrals.rate' => '12.50']);
        $this->coupon(['code' => 'SAVE20']);
        $user = $this->referred();
        $this->pay($user, 'SAVE20')->assertHasNoErrors(); // 15.20
        app(SubscriptionManager::class)->approve($this->latestRequest($user), $this->admin);

        $this->assertSame('1.90', (string) ReferralCommission::query()->withoutGlobalScopes()->sole()->amount); // 15.20 * 12.5% = 1.90
    }

    public function test_no_commission_for_users_who_were_not_referred_or_outside_the_window(): void
    {
        $this->approvePaymentOf($this->user);
        $late = $this->referred();
        $late->forceFill(['referred_at' => now()->subMonths(13)])->save();
        $this->approvePaymentOf($late);

        $this->assertSame(0, ReferralCommission::query()->withoutGlobalScopes()->count());
    }

    public function test_approval_respects_the_hold_period_and_payout_needs_the_minimum(): void
    {
        $user = $this->referred();
        $this->approvePaymentOf($user); // 19.00 -> 3.80
        $service = app(ReferralService::class);
        $c = ReferralCommission::query()->withoutGlobalScopes()->sole();

        $this->expectValidation(fn () => $service->approve($c, $this->admin), 'hold period');

        $this->travel(15)->days();
        $service->approve($c->fresh(), $this->admin);
        $this->assertSame('approved', $c->fresh()->status);

        $this->expectValidation(fn () => $service->markPaid($this->referrer, 'USD', $this->admin, 'BK-1'), 'below the minimum');

        config(['tradepilot.referrals.min_payout' => '3.00']);
        $paid = $service->markPaid($this->referrer, 'USD', $this->admin, 'BK-1');
        $this->assertCount(1, $paid);
        $this->assertSame(['paid', 'BK-1'], [$c->fresh()->status, $c->fresh()->payout_reference]);
        $this->expectValidation(fn () => $service->void($c->fresh(), $this->admin, 'refund'), 'cannot be voided');
        $this->assertSame(['USD' => ['paid' => '3.80']], $service->totals($this->referrer));
    }

    public function test_only_admins_can_approve_void_or_pay(): void
    {
        $this->approvePaymentOf($this->referred());
        $c = ReferralCommission::query()->withoutGlobalScopes()->sole();

        $this->expectException(AuthorizationException::class);
        app(ReferralService::class)->void($c, $this->referrer, 'mine');
    }

    public function test_admin_page_voids_commissions_and_users_see_only_their_own(): void
    {
        $this->approvePaymentOf($this->referred());
        $c = ReferralCommission::query()->withoutGlobalScopes()->sole();

        $this->actingAs($this->referrer);
        Livewire::test(AdminReferrals::class)->assertNotFound();
        Livewire::test(ReferralsPage::class)->assertSee($this->referrer->referral_code)->assertSee('3.80');

        $this->actingAs($this->user);
        Livewire::test(ReferralsPage::class)->assertDontSee('3.80');

        $this->actingAs($this->admin);
        Livewire::test(AdminReferrals::class)->call('startVoid', $c->id)->set('voidNote', 'Refunded')->call('confirmVoid')->assertHasNoErrors();
        $this->assertSame(['void', 'Refunded'], [$c->fresh()->status, $c->fresh()->note]);
    }

    private function expectValidation(callable $fn, string $message): void
    {
        try {
            $fn();
            $this->fail('Expected a validation error.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString($message, collect($e->errors())->flatten()->first());
        }
    }
}
