<?php

namespace Tests\Feature\Growth;

use App\Models\Plan;
use App\Models\ReferralCommission;
use App\Models\Subscription;
use App\Notifications\CommissionEarned;
use App\Notifications\FeedbackStatusChanged;
use App\Notifications\PaymentApproved;
use App\Notifications\PaymentRejected;
use App\Notifications\PaymentSubmitted;
use App\Notifications\PlanExpired;
use App\Notifications\RenewalReminder;
use App\Notifications\SupportTicketUpdated;
use App\Services\Billing\SubscriptionManager;
use App\Services\Growth\FeedbackService;
use App\Services\Growth\ReferralService;
use App\Services\Growth\SupportService;

class MarketingAndAccessTest extends GrowthTestCase
{
    public function test_landing_and_pricing_are_public_and_show_database_prices(): void
    {
        Plan::query()->where('slug', 'pro')->update(['price_monthly' => '21.00']);
        Plan::flushCache();

        $this->get('/')->assertOk()->assertSee('TradePilot')->assertSee('21.00')->assertSee(route('register'));
        $this->get('/pricing')->assertOk()->assertSee('21.00')->assertSee('Premium');
        $this->actingAs($this->user)->get('/')->assertOk()->assertSee('Open dashboard');
    }

    public function test_marketing_pages_make_no_profit_promises(): void
    {
        foreach (['/', '/pricing'] as $url) {
            $html = strtolower($this->get($url)->getContent());
            foreach (['guaranteed profit', 'guarantee profit', 'risk-free', 'get rich'] as $phrase) {
                $this->assertStringNotContainsString($phrase, $html, "$url contains \"$phrase\"");
            }
            $this->assertStringContainsString('risk', $html);
        }
    }

    public function test_growth_pages_need_a_verified_login(): void
    {
        $routes = ['referrals.index', 'support.index', 'feedback.index'];
        foreach ($routes as $route) {
            $this->get(route($route))->assertRedirect(route('login'));
        }
        foreach ($routes as $route) {
            $this->actingAs($this->user)->get(route($route))->assertOk();
        }
    }

    public function test_admin_growth_pages_are_404_for_customers_and_open_for_admins(): void
    {
        $ticket = app(SupportService::class)->open($this->user, 'Hi', 'other', 'Body');
        $urls = [
            route('admin.analytics'), route('admin.coupons'), route('admin.referrals'),
            route('admin.support.index'), route('admin.support.show', $ticket->public_id), route('admin.feedback'),
        ];
        foreach ($urls as $url) {
            $this->actingAs($this->user)->withSession(['auth.password_confirmed_at' => time()])->get($url)->assertNotFound();
            $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()])->get($url)->assertOk();
        }
    }

    public function test_every_email_renders(): void
    {
        $referrer = $this->customer();
        $referrer->ensureReferralCode();
        $buyer = $this->customer();
        app(ReferralService::class)->attach($buyer, $referrer->referral_code);
        $this->pay($buyer->fresh(), reference: 'TRXMAIL1')->assertHasNoErrors();
        $request = $this->latestRequest($buyer);
        $invoice = app(SubscriptionManager::class)->approve($request, $this->admin);
        $subscription = Subscription::query()->withoutGlobalScopes()->findOrFail($invoice->subscription_id);
        $ticket = app(SupportService::class)->open($buyer, 'Hello', 'other', 'Body');
        $item = app(FeedbackService::class)->submit($buyer, 'feature', 'Idea', 'Body');
        $commission = ReferralCommission::query()->withoutGlobalScopes()->sole();

        $notifications = [
            new PaymentSubmitted($request), new PaymentApproved($invoice), new PaymentRejected($request),
            new RenewalReminder($subscription, 7), new PlanExpired($subscription),
            new SupportTicketUpdated($ticket, toStaff: false), new SupportTicketUpdated($ticket, toStaff: true, isNew: true),
            new FeedbackStatusChanged($item), new CommissionEarned($commission),
        ];
        foreach ($notifications as $n) {
            $html = (string) $n->toMail($buyer)->render();
            $this->assertStringContainsString('TradePilot', $html, $n::class);
        }
    }
}
