<?php

namespace Tests\Feature\Billing;

use App\Actions\ProvisionNewUser;
use App\Enums\BillingCycle;
use App\Enums\PaymentRequestStatus;
use App\Enums\SubscriptionPlan;
use App\Enums\SubscriptionStatus;
use App\Livewire\Pages\Billing\Index as BillingPage;
use App\Livewire\Pages\Billing\Pay;
use App\Models\Invoice;
use App\Models\PaymentRequest;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\TradingAccount;
use App\Models\User;
use App\Services\Billing\SubscriptionManager;
use App\Services\PlatformSettings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

/**
 * Offline payments: the customer submits a transaction ID, nothing changes
 * until an admin approves; approval writes the invoice and activates the plan.
 */
class OfflinePaymentTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->user = User::factory()->create(['timezone' => 'Asia/Dhaka']);
        app(ProvisionNewUser::class)->handle($this->user);
        $this->admin = User::factory()->create();
        $this->admin->forceFill(['is_admin' => true])->save();
        $this->enableMethods();
    }

    private function enableMethods(): void
    {
        $methods = PlatformSettings::defaults()['payment_methods'];
        $methods[0]['account'] = '01711-111111';
        $methods[0]['enabled'] = true;
        app(PlatformSettings::class)->set('payment_methods', $methods);
    }

    private function submit(array $overrides = [], string $plan = 'pro', string $cycle = 'monthly')
    {
        $this->actingAs($this->user);

        return Livewire::test(Pay::class, ['plan' => $plan])
            ->set('cycle', $cycle)
            ->set('method', $overrides['method'] ?? 'bkash')
            ->set('reference', $overrides['reference'] ?? '8K2L 5q1x')
            ->set('sender', $overrides['sender'] ?? '01811-222222')
            ->set('paid_on', $overrides['paid_on'] ?? now('Asia/Dhaka')->toDateString())
            ->set('proof', $overrides['proof'] ?? null)
            ->call('submit');
    }

    public function test_submitting_a_payment_changes_nothing_until_an_admin_approves(): void
    {
        $this->submit(['proof' => UploadedFile::fake()->image('receipt.png')])->assertHasNoErrors()->assertRedirect(route('billing.index'));

        $request = PaymentRequest::query()->sole();
        $this->assertSame(PaymentRequestStatus::Pending, $request->status);
        $this->assertSame('8K2L5Q1X', $request->reference);           // normalised
        $this->assertSame('19.00', (string) $request->amount);         // plan price, not typed by the user
        $this->assertSame('USD', $request->currency);
        Storage::disk('local')->assertExists($request->proof_path);

        // Still Free, no invoice: returning from payment never activates anything.
        $this->assertSame(SubscriptionPlan::Free, $this->user->fresh()->subscription->plan);
        $this->assertSame(0, Invoice::query()->count());
        $this->get(route('billing.index'))->assertOk()->assertSee('Waiting for verification')->assertSee('8K2L5Q1X');
    }

    public function test_admin_approval_activates_the_plan_and_writes_an_exact_invoice(): void
    {
        $this->travelTo('2026-01-31 10:00:00');
        $this->submit([], 'pro', 'monthly');
        $request = PaymentRequest::query()->sole();

        $invoice = app(SubscriptionManager::class)->approve($request, $this->admin, 'Checked statement');

        $this->assertSame('19.00', (string) $invoice->total);
        $this->assertSame('19.00', (string) $invoice->subtotal);
        $this->assertSame('0.00', (string) $invoice->tax);
        $this->assertMatchesRegularExpression('/^TP-2026-\d{6}$/', $invoice->number);
        $this->assertSame('offline', $invoice->provider);
        $this->assertSame($request->public_id, $invoice->provider_invoice_id);

        $sub = $this->user->fresh()->subscription;
        $this->assertSame(SubscriptionPlan::Pro, $sub->plan);
        $this->assertSame(BillingCycle::Monthly, $sub->billing_cycle);
        $this->assertSame('2026-01-31 10:00:00', $sub->current_period_start->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2026-02-28 10:00:00', $sub->current_period_end->utc()->format('Y-m-d H:i:s')); // no overflow into March
        $this->assertSame(5, $this->user->fresh()->planLimit('trading_accounts'));

        // The old Free subscription is closed, exactly one is active.
        $this->assertSame(1, Subscription::query()->ownedBy($this->user)->where('status', 'active')->count());

        $request->refresh();
        $this->assertSame(PaymentRequestStatus::Approved, $request->status);
        $this->assertSame($this->admin->id, $request->reviewed_by);
        $this->assertSame($invoice->id, $request->invoice_id);

        // The customer sees the invoice and can open it; nobody else can.
        $this->actingAs($this->user)->get(route('billing.index'))->assertSee($invoice->number);
        $this->get(route('billing.invoice', $invoice))->assertOk()->assertSee('$19.00')->assertSee('8K2L5Q1X');
        $other = User::factory()->create();
        $this->actingAs($other)->get(route('billing.invoice', $invoice))->assertNotFound();

        // A review cannot happen twice.
        $this->expectException(ValidationException::class);
        app(SubscriptionManager::class)->approve($request, $this->admin);
    }

    public function test_paying_again_for_the_same_plan_extends_from_the_current_end(): void
    {
        $this->travelTo('2026-03-10 08:00:00');
        $this->submit(['reference' => 'FIRST001'], 'pro', 'monthly');
        app(SubscriptionManager::class)->approve(PaymentRequest::query()->sole(), $this->admin);

        $this->travelTo('2026-04-05 08:00:00');
        $this->submit(['reference' => 'SECOND02'], 'pro', 'yearly');
        $second = PaymentRequest::query()->where('reference', 'SECOND02')->sole();
        $this->assertSame('190.00', (string) $second->amount);
        $invoice = app(SubscriptionManager::class)->approve($second, $this->admin);

        $sub = $this->user->fresh()->subscription;
        $this->assertSame('2026-04-10', $invoice->period_start->utc()->toDateString());
        $this->assertSame('2027-04-10', $sub->current_period_end->utc()->toDateString());
        $this->assertSame(1, Subscription::query()->ownedBy($this->user)->where('plan', 'pro')->count());
        $this->assertSame(2, Invoice::query()->ownedBy($this->user)->count());
    }

    public function test_upgrading_to_another_plan_starts_now(): void
    {
        $this->travelTo('2026-05-01 00:00:00');
        $this->submit(['reference' => 'PRO00001'], 'pro');
        app(SubscriptionManager::class)->approve(PaymentRequest::query()->sole(), $this->admin);
        $this->travelTo('2026-05-15 00:00:00');
        $this->submit(['reference' => 'PREM0001'], 'premium');
        app(SubscriptionManager::class)->approve(PaymentRequest::query()->where('reference', 'PREM0001')->sole(), $this->admin);

        $sub = $this->user->fresh()->subscription;
        $this->assertSame(SubscriptionPlan::Premium, $sub->plan);
        $this->assertSame('2026-06-15', $sub->current_period_end->toDateString());
        $this->assertNull($this->user->fresh()->planLimit('trading_accounts'));
        $this->assertSame(SubscriptionStatus::Canceled, Subscription::query()->ownedBy($this->user)->where('plan', 'pro')->sole()->status);
    }

    public function test_duplicate_transaction_ids_and_bad_input_are_rejected(): void
    {
        $this->submit(['reference' => 'ABC12345'])->assertHasNoErrors();
        // Same ID again (any spacing/case), even from another user.
        $this->submit(['reference' => 'abc 12345'])->assertHasErrors(['reference']);
        $this->user = User::factory()->create(['timezone' => 'Asia/Dhaka']);
        $this->submit(['reference' => 'ABC12345'])->assertHasErrors(['reference']);

        $this->submit(['reference' => '<script>'])->assertHasErrors(['reference']);
        $this->submit(['reference' => 'ZZZ99999', 'paid_on' => now()->addDays(2)->toDateString()])->assertHasErrors(['paid_on']);
        $this->submit(['reference' => 'ZZZ99998', 'method' => 'nagad'])->assertHasErrors(['method']); // not enabled
        $this->submit(['reference' => 'ZZZ99997', 'proof' => UploadedFile::fake()->create('x.exe', 10, 'application/octet-stream')])->assertHasErrors(['proof']);

        // A rejected ID can be used again (e.g. after a typo was fixed).
        $request = PaymentRequest::query()->withoutGlobalScopes()->where('reference', 'ABC12345')->sole();
        app(SubscriptionManager::class)->reject($request, $this->admin, 'Not found in statement');
        $this->submit(['reference' => 'ABC12345'])->assertHasNoErrors();
    }

    public function test_free_plan_unavailable_methods_and_non_admins(): void
    {
        $this->actingAs($this->user);
        $this->get(route('billing.pay', 'free'))->assertNotFound();
        $this->get(route('billing.pay', 'nope'))->assertNotFound();

        $this->submit(['reference' => 'OKAY0001']);
        $request = PaymentRequest::query()->sole();
        try {
            app(SubscriptionManager::class)->approve($request, $this->user);
            $this->fail('A non-admin approved a payment.');
        } catch (AuthorizationException) {
            $this->assertSame(PaymentRequestStatus::Pending, $request->fresh()->status);
        }

        // With no enabled method, the payment page is closed and buttons are disabled.
        app(PlatformSettings::class)->set('payment_methods', PlatformSettings::defaults()['payment_methods']);
        $this->get(route('billing.pay', 'pro'))->assertNotFound();
        $this->get(route('billing.index'))->assertOk()->assertSee('Not available yet');
    }

    public function test_customer_can_cancel_a_pending_payment_but_not_someone_elses(): void
    {
        $this->submit(['reference' => 'CANCEL01', 'proof' => UploadedFile::fake()->image('r.jpg')]);
        $request = PaymentRequest::query()->sole();
        $path = $request->proof_path;

        $intruder = User::factory()->create();
        $this->actingAs($intruder);
        $this->get(route('payments.proof', $request->public_id))->assertNotFound();
        $this->expectsModelNotFoundFor(fn () => Livewire::test(BillingPage::class)->call('cancelPayment', $request->public_id));

        $this->actingAs($this->user)->get(route('payments.proof', $request->public_id))->assertOk();
        $this->actingAs($this->admin)->get(route('payments.proof', $request->public_id))->assertOk();

        $this->actingAs($this->user);
        Livewire::test(BillingPage::class)->call('cancelPayment', $request->public_id);
        $this->assertSame(PaymentRequestStatus::Canceled, $request->fresh()->status);
        Storage::disk('local')->assertMissing($path);
    }

    public function test_expired_plans_fall_back_to_free_after_the_grace_period(): void
    {
        config(['tradepilot.billing.grace_days' => 3]);
        $this->travelTo('2026-06-01 12:00:00');
        $this->submit(['reference' => 'EXP00001']);
        app(SubscriptionManager::class)->approve(PaymentRequest::query()->sole(), $this->admin);
        TradingAccount::factory()->count(3)->create(['user_id' => $this->user->id]);

        // Ends 2026-07-01 12:00; still inside grace on 07-04 11:00.
        $this->travelTo('2026-07-04 11:00:00');
        $this->assertSame(0, app(SubscriptionManager::class)->expireLapsed());
        $this->travelTo('2026-07-04 13:00:00');
        $this->assertSame(1, app(SubscriptionManager::class)->expireLapsed());

        $user = $this->user->fresh();
        $this->assertSame(SubscriptionPlan::Free, $user->subscription->plan);
        // Over the Free limit: data kept, new accounts blocked.
        $this->assertSame(3, TradingAccount::query()->ownedBy($user)->count());
        $this->assertFalse(Gate::forUser($user)->allows('create', TradingAccount::class));
        $this->artisan('tradepilot:expire-subscriptions')->assertSuccessful();
    }

    private function expectsModelNotFoundFor(callable $fn): void
    {
        try {
            $fn();
            $this->fail('Expected a not-found error.');
        } catch (ModelNotFoundException|NotFoundHttpException) {
            $this->assertTrue(true);
        }
    }
}
