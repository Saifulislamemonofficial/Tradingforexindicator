<?php

namespace Tests\Feature\Admin;

use App\Actions\ProvisionNewUser;
use App\Enums\BillingCycle;
use App\Enums\PaymentRequestStatus;
use App\Enums\SubscriptionPlan;
use App\Livewire\Admin\Payments\Index as PaymentsPage;
use App\Livewire\Admin\Plans;
use App\Livewire\Admin\Settings;
use App\Livewire\Admin\Users\Show as UserPage;
use App\Livewire\Auth\ConfirmPassword;
use App\Livewire\Auth\Login;
use App\Livewire\Pages\Billing\Pay;
use App\Models\ActivityLog;
use App\Models\Invoice;
use App\Models\PaymentRequest;
use App\Models\Plan;
use App\Models\TradingAccount;
use App\Models\User;
use App\Services\Admin\AdminMetrics;
use App\Services\Billing\SubscriptionManager;
use App\Services\PlatformSettings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Tests\TestCase;

class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['timezone' => 'UTC']);
        $this->admin->forceFill(['is_admin' => true])->save();
        app(ProvisionNewUser::class)->handle($this->admin);
        $this->customer = User::factory()->create(['email' => 'karim@example.com']);
        app(ProvisionNewUser::class)->handle($this->customer);
        $methods = PlatformSettings::defaults()['payment_methods'];
        $methods[0]['account'] = '01711-111111';
        $methods[0]['enabled'] = true;
        app(PlatformSettings::class)->set('payment_methods', $methods);
    }

    private function adminSession(): static
    {
        return $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()]);
    }

    private function pendingPayment(User $user, string $plan = 'pro', string $cycle = 'monthly', string $reference = 'TRX0001'): PaymentRequest
    {
        $model = Plan::forSlug($plan);
        $r = new PaymentRequest(['plan' => $plan, 'billing_cycle' => $cycle, 'method' => 'bkash', 'reference' => $reference, 'paid_on' => now()->toDateString()]);
        $r->user_id = $user->id;
        $r->amount = $model->price(BillingCycle::from($cycle));
        $r->currency = $model->currency;
        $r->status = PaymentRequestStatus::Pending;
        $r->save();

        return $r;
    }

    public function test_only_admins_reach_the_admin_area_and_password_is_reconfirmed(): void
    {
        $routes = ['admin.dashboard', 'admin.payments.index', 'admin.users.index', 'admin.subscriptions.index', 'admin.plans', 'admin.revenue', 'admin.settings', 'admin.revenue.export'];

        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
        foreach ($routes as $route) {
            $this->actingAs($this->customer)->get(route($route))->assertNotFound();
        }
        $this->actingAs($this->customer)->get(route('admin.users.show', $this->admin))->assertNotFound();

        // Admin without a recent password confirmation is asked for it.
        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertRedirect(route('password.confirm'));
        Livewire::test(ConfirmPassword::class)->set('password', 'wrong')->call('confirm')->assertHasErrors('password');
        Livewire::test(ConfirmPassword::class)->set('password', 'password')->call('confirm')->assertHasNoErrors();
        $this->assertNotNull(session('auth.password_confirmed_at'));

        foreach ($routes as $route) {
            $this->adminSession()->get(route($route))->assertOk();
        }
        $this->adminSession()->get(route('admin.users.show', $this->customer))->assertOk()->assertSee('karim@example.com');

        // Livewire actions re-check admin access too.
        $this->actingAs($this->customer);
        Livewire::test(Plans::class)->assertNotFound();
        Livewire::test(PaymentsPage::class)->assertNotFound();
    }

    public function test_admin_approves_and_rejects_payments_from_the_queue(): void
    {
        $approve = $this->pendingPayment($this->customer, 'pro', 'yearly', 'APPROVE1');
        $reject = $this->pendingPayment($this->customer, 'premium', 'monthly', 'REJECT01');
        $this->adminSession()->get(route('admin.payments.index'))->assertSee('APPROVE1')->assertSee('REJECT01');

        $this->actingAs($this->admin);
        Livewire::test(PaymentsPage::class)
            ->call('review', $approve->public_id, 'approve')
            ->call('submitReview')->assertHasErrors('confirmed') // must tick "found in statement"
            ->set('confirmed', true)->call('submitReview')->assertHasNoErrors();

        $this->assertSame(PaymentRequestStatus::Approved, $approve->fresh()->status);
        $this->assertSame(SubscriptionPlan::Pro, $this->customer->fresh()->subscription->plan);
        $this->assertSame('190.00', (string) Invoice::query()->withoutGlobalScopes()->sole()->total);

        Livewire::test(PaymentsPage::class)
            ->call('review', $reject->public_id, 'reject')
            ->call('submitReview')->assertHasErrors('adminNote')
            ->set('adminNote', 'No matching transaction')->call('submitReview')->assertHasNoErrors();
        $this->assertSame(PaymentRequestStatus::Rejected, $reject->fresh()->status);
        $this->assertSame(1, Invoice::query()->withoutGlobalScopes()->count());

        $this->assertTrue(ActivityLog::query()->withoutGlobalScopes()->where('event', 'admin.payment_approved')->exists());
        $this->assertTrue(ActivityLog::query()->withoutGlobalScopes()->where('event', 'admin.payment_rejected')->exists());

        // The customer sees the rejection reason.
        $this->actingAs($this->customer)->get(route('billing.index'))->assertSee('No matching transaction');
    }

    public function test_metrics_are_exact_and_exclude_complimentary_plans(): void
    {
        $this->travelTo('2026-03-15 09:00:00');
        $manager = app(SubscriptionManager::class);
        $b = User::factory()->create();
        $c = User::factory()->create();
        $d = User::factory()->create();

        $manager->approve($this->pendingPayment($this->customer, 'pro', 'monthly', 'A1'), $this->admin);   // 19.00 MRR
        $manager->approve($this->pendingPayment($b, 'premium', 'yearly', 'B1'), $this->admin);            // 490 / 12 = 40.83
        $manager->grantComplimentary($c, Plan::forSlug('premium'), now()->addMonth(), $this->admin, 'Partner');
        $this->pendingPayment($d, 'pro', 'monthly', 'D1');                                                 // pending only

        $metrics = app(AdminMetrics::class);
        $this->assertSame(['USD' => '59.83'], $metrics->mrr());
        $this->assertSame(2, $metrics->payingCustomers());
        $this->assertSame(['USD' => ['amount' => '509.00', 'count' => 2]], $metrics->revenue(CarbonImmutable::parse('2026-03-01'), CarbonImmutable::parse('2026-04-01')));
        $this->assertSame([], $metrics->revenue(CarbonImmutable::parse('2026-02-01'), CarbonImmutable::parse('2026-03-01')));
        $this->assertSame(['USD' => ['pro' => '19.00', 'premium' => '490.00']], $metrics->revenueByPlan(CarbonImmutable::parse('2026-03-01'), CarbonImmutable::parse('2026-04-01')));
        $this->assertSame(['count' => 1, 'amounts' => ['USD' => '19.00']], $metrics->pendingPayments());
        // admin, customer(pro), b(premium), c(premium comp), d(free)
        $this->assertSame(['free' => 2, 'pro' => 1, 'premium' => 2], $metrics->planDistribution());

        $monthly = $metrics->monthlyRevenue('UTC', 3);
        $this->assertSame(['Jan 2026', 'Feb 2026', 'Mar 2026'], $monthly['labels']);
        $this->assertSame(['USD' => ['0.00', '0.00', '509.00']], $monthly['totals']);

        // The CSV export lists both paid invoices with exact totals.
        $csv = $this->adminSession()->get(route('admin.revenue.export', ['from' => '2026-03-01', 'to' => '2026-03-31']))->assertOk()->streamedContent();
        $this->assertStringContainsString(',19.00,USD,paid', $csv);
        $this->assertStringContainsString(',490.00,USD,paid', $csv);
        $this->assertSame(3, substr_count(trim($csv), "\r\n") + 1);
        $this->adminSession()->get(route('admin.dashboard'))->assertOk()->assertSee('$59.83');
    }

    public function test_admin_edits_plan_limits_and_prices_with_validation(): void
    {
        $this->actingAs($this->admin);
        $free = Plan::forSlug('free');
        $pro = Plan::forSlug('pro');

        Livewire::test(Plans::class)->call('edit', $free->id)->set('price_monthly', '5')->call('save')->assertHasErrors('price_monthly');
        Livewire::test(Plans::class)->call('edit', $pro->id)->set('price_monthly', '19.999')->call('save')->assertHasErrors('price_monthly');
        Livewire::test(Plans::class)->call('edit', $pro->id)->set('limits.trading_accounts', '-1')->call('save')->assertHasErrors('limits.trading_accounts');

        Livewire::test(Plans::class)->call('edit', $free->id)
            ->set('limits.trading_accounts', '2')
            ->set('features', "Two accounts\n\nCSV import")
            ->call('save')->assertHasNoErrors();
        Livewire::test(Plans::class)->call('edit', $pro->id)
            ->set('price_monthly', '24.50')->set('unlimited.trading_accounts', true)
            ->call('save')->assertHasNoErrors();

        $this->assertSame(['Two accounts', 'CSV import'], Plan::forSlug('free')->features);
        $this->assertSame('24.50', (string) Plan::forSlug('pro')->price_monthly);
        $this->assertNull(Plan::forSlug('pro')->limit('trading_accounts'));

        // The new Free limit is enforced immediately.
        TradingAccount::factory()->create(['user_id' => $this->customer->id]);
        $this->assertTrue(Gate::forUser($this->customer->fresh())->allows('create', TradingAccount::class));
        TradingAccount::factory()->create(['user_id' => $this->customer->id]);
        $this->assertFalse(Gate::forUser($this->customer->fresh())->allows('create', TradingAccount::class));

        // New payments use the new price.
        $this->actingAs($this->customer);
        Livewire::test(Pay::class, ['plan' => 'pro'])
            ->set('reference', 'NEWPRICE1')->call('submit')->assertHasNoErrors();
        $this->assertSame('24.50', (string) PaymentRequest::query()->sole()->amount);
        $this->assertTrue(ActivityLog::query()->withoutGlobalScopes()->where('event', 'admin.plan_updated')->count() === 2);
    }

    public function test_suspension_blocks_access_and_complimentary_plans_need_no_payment(): void
    {
        $this->actingAs($this->admin);
        Livewire::test(UserPage::class, ['user' => $this->admin])->set('suspensionReason', 'Testing self')->call('suspend')->assertForbidden();

        Livewire::test(UserPage::class, ['user' => $this->customer])
            ->call('suspend')->assertHasErrors('suspensionReason')
            ->set('suspensionReason', 'Chargeback abuse')->call('suspend')->assertHasNoErrors();
        $this->assertTrue($this->customer->fresh()->isSuspended());

        // Signed-in session is ended on the next request; login is refused.
        $this->actingAs($this->customer->fresh())->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
        Livewire::test(Login::class)->set('email', 'karim@example.com')->set('password', 'password')->call('login')->assertHasErrors('email');
        $this->assertGuest();

        $this->actingAs($this->admin);
        Livewire::test(UserPage::class, ['user' => $this->customer])->call('restore');
        $this->assertFalse($this->customer->fresh()->isSuspended());

        Livewire::test(UserPage::class, ['user' => $this->customer])
            ->set('grantPlan', 'premium')->set('grantUntil', now()->addDays(10)->toDateString())->set('grantNote', 'Beta tester')
            ->call('grant')->assertHasNoErrors();
        $sub = $this->customer->fresh()->subscription;
        $this->assertSame(SubscriptionPlan::Premium, $sub->plan);
        $this->assertTrue($sub->isComplimentary());
        $this->assertSame('0.00', (string) $sub->price);
        $this->assertSame(0, Invoice::query()->withoutGlobalScopes()->count());

        Livewire::test(UserPage::class, ['user' => $this->customer])->call('endSubscription', $sub->id);
        $this->assertSame(SubscriptionPlan::Free, $this->customer->fresh()->subscription->plan);
    }

    public function test_platform_settings_control_registration_announcement_and_payment_methods(): void
    {
        $this->actingAs($this->admin);
        Livewire::test(Settings::class)
            ->set('methods.1.enabled', true)->set('methods.1.account', '')
            ->call('save')->assertHasErrors('methods.1.account');

        Livewire::test(Settings::class)
            ->set('registration_open', false)
            ->set('announcement', 'Maintenance on Friday 22:00')
            ->set('methods.1.enabled', true)->set('methods.1.account', '01922-333333')
            ->set('methods.1.key', 'evil')
            ->call('save')->assertHasNoErrors();

        $settings = app(PlatformSettings::class);
        $this->assertFalse($settings->registrationOpen());
        $this->assertSame(['bkash', 'nagad'], array_column($settings->paymentMethods(), 'key'));

        $this->get(route('dashboard'))->assertSee('Maintenance on Friday 22:00');

        auth()->logout();
        $this->get(route('register'))->assertForbidden();
        $this->get(route('login'))->assertDontSee('Create an account');
    }
}
