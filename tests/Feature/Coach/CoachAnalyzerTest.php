<?php

namespace Tests\Feature\Coach;

use App\Enums\CoachPeriod;
use App\Models\Broker;
use App\Models\RiskSetting;
use App\Models\Trade;
use App\Models\TradingAccount;
use App\Models\User;
use App\Services\Coach\CoachAnalyzer;
use App\Services\Coach\CoachInsights;
use App\Services\Coach\CoachOutputGuard;
use Carbon\CarbonImmutable;
use Database\Seeders\BrokerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * One hand-built week (Mon 16 – Sun 22 Nov 2026, UTC). Every expected value
 * is worked out in the comments.
 *
 *  #   opened            closed  net    vol   session   notes
 *  T1  Mon 08:00         09:00   -50    0.10  London    moved SL, broke plan
 *  T2  Mon 09:10         10:00   -30    0.20  London    10 min after T1's loss, larger volume; moved SL + revenge tag, broke plan
 *  T3  Mon 13:00         14:00  +100    0.10  Overlap   followed plan
 *  T4  Tue 13:00         13:30   +40    0.10  Overlap   followed plan
 *  T5  Tue 14:00         15:00   -20    0.10  Overlap   no stop loss (30 min after a win: not revenge)
 *  T6  Tue 15:10         15:40   +25    0.05  Overlap   10 min after T5's loss, smaller volume
 *  T7  Wed 17:00         17:10   +10    0.10  New York
 *  T8  Wed 17:40         17:50   -10    0.10  New York
 *  T9  Wed 18:30         18:40   -10    0.10  New York  40 min after a loss: outside the window
 *  T10 Wed 19:20         19:30   -10    0.10  New York  40 min after a loss: outside the window
 */
class CoachAnalyzerTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private TradingAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(BrokerSeeder::class);
        $this->user = User::factory()->create(['timezone' => 'UTC', 'base_currency' => 'USD']);
        $this->account = $this->account($this->user, 'USD');
        RiskSetting::factory()->create(['user_id' => $this->user->id, 'trading_account_id' => null, 'max_trades_per_day' => 3]);

        $this->trade('-50', '2026-11-16 08:00', '2026-11-16 09:00', '0.10', ['mistake_tags' => ['moved_stop_loss'], 'followed_plan' => false]);
        $this->trade('-30', '2026-11-16 09:10', '2026-11-16 10:00', '0.20', ['mistake_tags' => ['moved_stop_loss', 'revenge_trade'], 'followed_plan' => false]);
        $this->trade('100', '2026-11-16 13:00', '2026-11-16 14:00', '0.10', ['followed_plan' => true, 'trading_strategy_id' => null]);
        $this->trade('40', '2026-11-17 13:00', '2026-11-17 13:30', '0.10', ['followed_plan' => true]);
        $this->trade('-20', '2026-11-17 14:00', '2026-11-17 15:00', '0.10', ['stop_loss' => null]);
        $this->trade('25', '2026-11-17 15:10', '2026-11-17 15:40', '0.05');
        $this->trade('10', '2026-11-18 17:00', '2026-11-18 17:10', '0.10');
        $this->trade('-10', '2026-11-18 17:40', '2026-11-18 17:50', '0.10');
        $this->trade('-10', '2026-11-18 18:30', '2026-11-18 18:40', '0.10');
        $this->trade('-10', '2026-11-18 19:20', '2026-11-18 19:30', '0.10');

        // Previous week: one winner of 20.
        $this->trade('20', '2026-11-10 10:00', '2026-11-10 11:00', '0.10');

        // Not part of the report: another currency, another user, an open trade.
        $this->trade('500', '2026-11-17 10:00', '2026-11-17 11:00', '0.10', [], $this->account($this->user, 'EUR'));
        $other = User::factory()->create(['timezone' => 'UTC']);
        $this->trade('-999', '2026-11-17 10:00', '2026-11-17 11:00', '0.10', [], $this->account($other, 'USD'));
        Trade::factory()->open()->create(['user_id' => $this->user->id, 'trading_account_id' => $this->account->id, 'opened_at' => '2026-11-18 10:00:00']);
    }

    private function account(User $user, string $currency): TradingAccount
    {
        return TradingAccount::factory()->create([
            'user_id' => $user->id,
            'broker_id' => Broker::where('slug', 'exness')->value('id'),
            'currency' => $currency,
        ]);
    }

    private function trade(string $net, string $opened, string $closed, string $volume, array $attributes = [], ?TradingAccount $account = null): Trade
    {
        $account ??= $this->account;

        return Trade::factory()->create(array_merge([
            'user_id' => $account->user_id,
            'trading_account_id' => $account->id,
            'symbol' => 'EURUSD',
            'direction' => 'buy',
            'status' => 'closed',
            'volume' => $volume,
            'opened_at' => CarbonImmutable::parse($opened, 'UTC'),
            'closed_at' => CarbonImmutable::parse($closed, 'UTC'),
            'profit' => $net,
            'commission' => '0',
            'swap' => '0',
            'emotion' => null,
            'followed_plan' => null,
            'mistake_tags' => null,
        ], $attributes));
    }

    private function facts(): array
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-25 12:00', 'UTC'));

        return app(CoachAnalyzer::class)->facts($this->user, CoachPeriod::Weekly, CarbonImmutable::parse('2026-11-18'), 'USD');
    }

    public function test_summary_previous_period_and_streaks(): void
    {
        $f = $this->facts();

        $this->assertSame(['start' => '2026-11-16', 'end' => '2026-11-22', 'complete' => true], array_intersect_key($f['period'], array_flip(['start', 'end', 'complete'])));
        $s = $f['summary'];
        // -50-30+100+40-20+25+10-10-10-10 = 45 ; wins 4 of 10 ; 175 / 130 = 1.346
        $this->assertSame([10, 4, 6, '40.00', '175.00', '130.00', '45.00', '1.35', '43.75', '-21.67'],
            [$s['total'], $s['wins'], $s['losses'], $s['win_rate'], $s['gross_profit'], $s['gross_loss'], $s['net_profit'], $s['profit_factor'], $s['average_win'], $s['average_loss']]);
        $this->assertTrue($f['sample']['small_sample'] === false);

        // Previous week: 1 trade, +20 ; change 45 - 20 = 25 ; win rate 40 - 100 = -60
        $this->assertSame(['total' => 1, 'net_profit' => '20.00', 'net_profit_change' => '25.00', 'win_rate_change' => '-60.00', 'trades_change' => 9],
            array_intersect_key($f['previous'], array_flip(['total', 'net_profit', 'net_profit_change', 'win_rate_change', 'trades_change'])));

        // L L W W L W W L L L
        $this->assertSame(['longest_winning' => 2, 'longest_losing' => 3, 'current' => '3 losses'], $f['streaks']);
    }

    public function test_sessions_mistakes_plan_and_risk(): void
    {
        $f = $this->facts();

        $sessions = collect($f['sessions'])->map(fn ($r) => [$r['total'], $r['net_profit'], $r['win_rate']])->all();
        $this->assertSame([[2, '-80.00', '0.00'], [4, '145.00', '75.00'], [4, '-20.00', '25.00']], $sessions); // London, Overlap, New York
        $this->assertSame('London (07–12 UTC)', $f['sessions'][0]['label']);

        $mistakes = collect($f['psychology']['mistakes'])->map(fn ($r) => [$r['key'], $r['total'], $r['net_profit']])->all();
        $this->assertSame([['moved_stop_loss', 2, '-80.00'], ['revenge_trade', 1, '-30.00']], $mistakes);

        $p = $f['psychology'];
        $this->assertSame([4, '40.00', 4, '50.00', '140.00', '-80.00'], [$p['journaled'], $p['coverage'], $p['plan_answered'], $p['plan_adherence'], $p['plan_followed']['net_profit'], $p['plan_broken']['net_profit']]);
        $this->assertSame(['without_stop_loss' => 1, 'net_without_stop_loss' => '-20.00', 'with_defined_risk' => 10], $f['risk']);
    }

    public function test_overtrading_against_the_daily_limit(): void
    {
        $o = $this->facts()['overtrading'];

        // Days: Mon 3, Tue 3, Wed 4 ; limit 3 (risk rule) → Wednesday only.
        $this->assertSame([3, 'risk_rule', 3, '3.0', 4], [$o['threshold'], $o['threshold_source'], $o['active_days'], $o['median_trades_per_day'], $o['max_trades_in_a_day']]);
        $this->assertSame([['date' => '2026-11-18', 'trades' => 4, 'net_profit' => '-20.00']], $o['days']);
        // Wednesday: 1 win of 4 ; other days: 3 wins of 6, net 65
        $this->assertSame([4, '-20.00', '25.00', '50.00', '65.00'], [$o['trades_on_those_days'], $o['net_on_those_days'], $o['win_rate_on_those_days'], $o['win_rate_other_days'], $o['net_other_days']]);
    }

    public function test_overtrading_without_a_risk_rule_uses_the_typical_day(): void
    {
        RiskSetting::query()->ownedBy($this->user)->delete();
        $o = $this->facts()['overtrading'];

        // max(floor 5, 2 × median 3) = 6 → no day above it
        $this->assertSame([6, 'typical_day', []], [$o['threshold'], $o['threshold_source'], $o['days']]);
    }

    public function test_revenge_trading(): void
    {
        $r = $this->facts()['revenge'];

        // T2 (after T1, 0.20 > 0.10) and T6 (after T5, 0.05 < 0.10): -30 + 25 = -5
        $this->assertSame([30, 2, '-5.00', '50.00', 1, 1], [$r['window_minutes'], $r['trades'], $r['net_profit'], $r['win_rate'], $r['with_larger_volume'], $r['tagged_by_user']]);
        $this->assertSame(['2026-11-16 09:10', 10, '-50.00', '0.2000', '0.1000', '-30.00'],
            [$r['examples'][0]['opened_at'], $r['examples'][0]['minutes_after_loss'], $r['examples'][0]['loss_before'], $r['examples'][0]['volume'], $r['examples'][0]['volume_before'], $r['examples'][0]['net_profit']]);
    }

    public function test_rule_based_insights_quote_only_facts(): void
    {
        $facts = $this->facts();
        $insights = app(CoachInsights::class)->build($facts);

        $this->assertSame('Profitable period: net 45.00 USD from 10 trades', $insights['headline']);
        $titles = array_column($insights['observations'], 'title');
        $this->assertContains('Recurring mistake: Moved stop loss', $titles);
        $this->assertContains('Overtrading on 1 day', $titles);
        $this->assertContains('Trades right after a loss', $titles);
        $this->assertContains('Trades without a stop loss', $titles);
        $this->assertContains('Respect your daily trade limit', array_column($insights['suggestions'], 'title'));
        $this->assertContains('Only take trades that fit your plan', array_column($insights['suggestions'], 'title'));

        // The baseline itself passes the grounding check.
        $this->assertTrue(app(CoachOutputGuard::class)->check($insights, $facts, [])['ok']);
    }

    public function test_empty_period(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-25 12:00', 'UTC'));
        $f = app(CoachAnalyzer::class)->facts($this->user, CoachPeriod::Monthly, CarbonImmutable::parse('2026-06-10'), 'USD');

        $this->assertSame(['2026-06-01', '2026-06-30', 0], [$f['period']['start'], $f['period']['end'], $f['summary']['total']]);
        $this->assertNull($f['previous']);
        $this->assertSame('No closed trades in this period', app(CoachInsights::class)->build($f)['headline']);
    }
}
