<?php

namespace Tests\Feature\Growth;

use App\Livewire\Admin\Analytics;
use App\Models\TradingAccount;
use App\Models\User;
use App\Services\Admin\BusinessAnalytics;
use App\Services\Billing\SubscriptionManager;
use App\Services\Growth\SupportService;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

/**
 * Every number below was worked out by hand from the records the test
 * creates through the real payment flow.
 */
class BusinessAnalyticsTest extends GrowthTestCase
{
    public function test_monthly_rows_funnel_and_support_numbers(): void
    {
        User::query()->update(['created_at' => '2025-01-01 00:00:00']);
        $this->coupon(['code' => 'SAVE20']);

        // Sep 10: A pays Pro monthly 19.00, period Sep 10 - Oct 10.
        $this->travelTo(Carbon::parse('2026-09-10 08:00', 'UTC'));
        $a = $this->customer();
        TradingAccount::factory()->for($a)->create();
        $this->pay($a, reference: 'TRXA0001')->assertHasNoErrors();
        app(SubscriptionManager::class)->approve($this->latestRequest($a), $this->admin);

        // Oct 5: B pays Pro yearly 190.00 - 20% = 152.00, period to Oct 2027.
        $this->travelTo(Carbon::parse('2026-10-05 08:00', 'UTC'));
        $b = $this->customer();
        $this->pay($b, 'SAVE20', cycle: 'yearly', reference: 'TRXB0001')->assertHasNoErrors();
        app(SubscriptionManager::class)->approve($this->latestRequest($b), $this->admin);
        $c = $this->customer(); // signs up, never pays

        // Support: answered after 3 hours; another waiting since 06:00 on Oct 31.
        $this->travelTo(Carbon::parse('2026-10-20 10:00', 'UTC'));
        $t = app(SupportService::class)->open($a, 'Sync', 'sync', 'Help');
        $this->travelTo(Carbon::parse('2026-10-20 13:00', 'UTC'));
        app(SupportService::class)->staffReply($t, $this->admin, 'Done');
        $this->travelTo(Carbon::parse('2026-10-31 06:00', 'UTC'));
        app(SupportService::class)->open($c, 'Question', 'other', 'Hi');

        $this->travelTo(Carbon::parse('2026-10-31 12:00', 'UTC'));
        $report = app(BusinessAnalytics::class)->report('UTC', 2);

        [$sep, $oct] = $report['months'];
        $this->assertSame(
            ['2026-09', 1, 1, 1, 0, 1, 1, 0, null, ['USD' => '19.00'], ['USD' => '0.00']],
            [$sep['month'], $sep['signups'], $sep['activated'], $sep['converted'], $sep['paying_start'], $sep['paying_end'], $sep['new_paying'], $sep['churned'], $sep['churn_rate'], $sep['revenue'], $sep['discounts']],
        );
        $this->assertSame(
            ['2026-10', 2, 0, 1, 1, 1, 1, 1, '100.00', ['USD' => '152.00'], ['USD' => '38.00']],
            [$oct['month'], $oct['signups'], $oct['activated'], $oct['converted'], $oct['paying_start'], $oct['paying_end'], $oct['new_paying'], $oct['churned'], $oct['churn_rate'], $oct['revenue'], $oct['discounts']],
        );

        $this->assertSame(['users' => 5, 'verified' => 5, 'activated' => 1, 'journaling' => 0, 'converted' => 2], $report['funnel']);
        $this->assertSame(1, $report['paying']);
        $this->assertSame(['redeemed' => 1, 'pending' => 0, 'discount' => ['USD' => '38.00']], $report['coupons']);
        $this->assertSame(['open' => 1, 'waiting_hours' => '6.0', 'median_first_response_hours' => '3.0', 'last_30_days' => 2], $report['support']);

        $this->actingAs($this->admin);
        Livewire::test(Analytics::class)->assertOk()->assertSee('152.00');
        $this->actingAs($a);
        Livewire::test(Analytics::class)->assertNotFound();
    }

    public function test_an_empty_database_reports_zeros_not_made_up_numbers(): void
    {
        $report = app(BusinessAnalytics::class)->report('Asia/Dhaka', 3);
        $this->assertCount(3, $report['months']);
        $this->assertSame([], $report['mrr']);
        $this->assertSame(0, $report['paying']);
        $this->assertSame(null, $report['support']['median_first_response_hours']);
        $this->assertSame([], $report['months'][2]['revenue']);
    }
}
