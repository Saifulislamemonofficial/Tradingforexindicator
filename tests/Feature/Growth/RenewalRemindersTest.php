<?php

namespace Tests\Feature\Growth;

use App\Enums\SubscriptionStatus;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\PaymentApproved;
use App\Notifications\PaymentRejected;
use App\Notifications\PaymentSubmitted;
use App\Notifications\PlanExpired;
use App\Notifications\RenewalReminder;
use App\Services\Billing\SubscriptionManager;
use App\Services\Growth\RenewalReminders;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

class RenewalRemindersTest extends GrowthTestCase
{
    private Subscription $subscription;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->subscription = $this->paidSubscription($this->user);
    }

    private function paidSubscription(User $user): Subscription
    {
        $this->pay($user, reference: 'TRX-'.$user->id)->assertHasNoErrors();
        $invoice = app(SubscriptionManager::class)->approve($this->latestRequest($user), $this->admin);

        return Subscription::query()->withoutGlobalScopes()->findOrFail($invoice->subscription_id);
    }

    /** An instant that is $days (rounded up) before the period end. */
    private function daysBefore(int $days): Carbon
    {
        return $this->subscription->current_period_end->copy()->subDays($days)->addHours(2);
    }

    public function test_reminders_go_out_7_days_and_1_day_before_and_only_once_each(): void
    {
        $reminders = app(RenewalReminders::class);

        $this->assertSame(0, $reminders->send($this->daysBefore(10)));
        $this->assertSame(1, $reminders->send($this->daysBefore(7)));
        $this->assertSame(0, $reminders->send($this->daysBefore(7)->addHour()));
        $this->assertSame(0, $reminders->send($this->daysBefore(3)));
        $this->assertSame(1, $reminders->send($this->daysBefore(1)));

        Notification::assertSentToTimes($this->user, RenewalReminder::class, 2);
        Notification::assertSentTo($this->user, RenewalReminder::class, fn (RenewalReminder $n) => $n->days === 1);
    }

    public function test_opted_out_suspended_and_pending_payment_users_are_skipped(): void
    {
        $reminders = app(RenewalReminders::class);
        $this->user->forceFill(['product_emails' => false])->save();
        $this->assertSame(0, $reminders->send($this->daysBefore(7)));

        $this->user->forceFill(['product_emails' => true, 'suspended_at' => now()])->save();
        $this->assertSame(0, $reminders->send($this->daysBefore(7)));

        $this->user->forceFill(['suspended_at' => null])->save();
        $this->pay(reference: 'RENEW-1')->assertHasNoErrors(); // renewal already submitted
        $this->assertSame(0, $reminders->send($this->daysBefore(7)));
        Notification::assertNotSentTo($this->user, RenewalReminder::class);
    }

    public function test_free_and_expired_plans_get_no_reminder(): void
    {
        $this->subscription->forceFill(['status' => SubscriptionStatus::Expired])->save();
        $this->assertSame(0, app(RenewalReminders::class)->send($this->daysBefore(1)));
    }

    public function test_the_scheduled_command_runs(): void
    {
        $this->artisan('tradepilot:renewal-reminders')->assertSuccessful();
    }

    public function test_payment_lifecycle_and_expiry_emails(): void
    {
        Notification::assertSentTo($this->user, PaymentSubmitted::class);
        Notification::assertSentTo($this->user, PaymentApproved::class);

        $other = $this->customer();
        $this->pay($other, reference: 'BAD-REF')->assertHasNoErrors();
        app(SubscriptionManager::class)->reject($this->latestRequest($other), $this->admin, 'Reference not found');
        Notification::assertSentTo($other, PaymentRejected::class);

        $expired = app(SubscriptionManager::class)->expireLapsed($this->subscription->current_period_end->copy()->addDays(4));
        $this->assertSame(1, $expired);
        Notification::assertSentTo($this->user, PlanExpired::class);
    }
}
