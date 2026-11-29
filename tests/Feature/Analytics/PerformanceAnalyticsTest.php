<?php

namespace Tests\Feature\Analytics;

use App\Livewire\Pages\Dashboard;
use App\Models\Broker;
use App\Models\Trade;
use App\Models\TradingAccount;
use App\Models\TradingStrategy;
use App\Models\User;
use App\Services\Analytics\MarketSession;
use App\Services\Analytics\PerformanceAnalytics;
use App\Services\Analytics\PerformanceFilters;
use App\Services\Analytics\TradeStats;
use Carbon\CarbonImmutable;
use Database\Seeders\BrokerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Every expected number is worked out by hand in the comments.
 */
class PerformanceAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private TradingAccount $exness;

    private TradingAccount $xm;

    private PerformanceAnalytics $analytics;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(BrokerSeeder::class);
        $this->analytics = new PerformanceAnalytics;
        $this->user = User::factory()->create(['timezone' => 'UTC', 'base_currency' => 'USD']);
        $this->exness = $this->account('exness', 'Exness Raw', '1000.00', 'USD');
        $this->xm = $this->account('xm', 'XM Standard', '500.00', 'USD');
    }

    private function account(string $broker, string $name, string $initial, string $currency, ?User $user = null): TradingAccount
    {
        return TradingAccount::factory()->create([
            'user_id' => ($user ?? $this->user)->id,
            'broker_id' => Broker::where('slug', $broker)->value('id'),
            'name' => $name,
            'initial_balance' => $initial,
            'current_balance' => $initial,
            'current_equity' => $initial,
            'currency' => $currency,
        ]);
    }

    private function trade(TradingAccount $account, string $net, string $closedAt, array $attributes = []): Trade
    {
        $closed = CarbonImmutable::parse($closedAt, 'UTC');

        return Trade::factory()->create(array_merge([
            'user_id' => $account->user_id,
            'trading_account_id' => $account->id,
            'symbol' => 'EURUSD',
            'direction' => 'buy',
            'status' => 'closed',
            'opened_at' => $closed->subHour(),
            'closed_at' => $closed,
            'profit' => $net,
            'commission' => '0',
            'swap' => '0',
            'risk_amount' => '50.00',
        ], $attributes));
    }

    private function report(array $filters = []): array
    {
        return $this->analytics->report($this->user, new PerformanceFilters(...$filters));
    }

    public function test_trade_stats_definitions(): void
    {
        // Starting 1000: +100 → 1100 (peak), −50 → 1050, −150 → 900, 0 → 900, +300 → 1200
        $s = new TradeStats('1000');
        foreach ([['100', '2.00'], ['-50', '-1.00'], ['-150', '-3.00'], ['0', '0.00'], ['300', null]] as [$net, $r]) {
            $s->add($net, $r);
        }

        $this->assertSame([5, 2, 2, 1], [$s->total, $s->wins, $s->losses, $s->breakeven]);
        $this->assertSame('40.00', $s->winRate());          // 2 ÷ 5
        $this->assertSame('400.00', $s->grossProfit());     // 100 + 300
        $this->assertSame('200.00', $s->grossLoss());       // 50 + 150
        $this->assertSame('200.00', $s->netProfit());
        $this->assertSame('2.00', $s->profitFactor());      // 400 ÷ 200
        $this->assertSame('-0.50', $s->averageR());         // (2 − 1 − 3 + 0) ÷ 4
        $this->assertSame(4, $s->rCount());
        $this->assertSame('200.00', $s->averageWin());      // 400 ÷ 2
        $this->assertSame('-100.00', $s->averageLoss());    // −200 ÷ 2
        $this->assertSame('200.00', $s->maxDrawdown());     // 1100 → 900
        $this->assertSame('18.18', $s->maxDrawdownPercent()); // 200 ÷ 1100
        $this->assertSame('1200.00', $s->equity());
    }

    public function test_empty_and_one_sided_sets(): void
    {
        $empty = new TradeStats('500');
        $this->assertNull($empty->winRate());
        $this->assertNull($empty->profitFactor());
        $this->assertNull($empty->averageR());
        $this->assertSame('0.00', $empty->maxDrawdown());

        $winsOnly = new TradeStats('0');
        $winsOnly->add('10.00');
        $winsOnly->add('20.00');
        $this->assertNull($winsOnly->profitFactor()); // no losses: undefined, never "infinite"
        $this->assertNull($winsOnly->averageLoss());
        $this->assertSame('100.00', $winsOnly->winRate());
    }

    public function test_decimal_precision_is_exact(): void
    {
        $s = new TradeStats('0');
        for ($i = 0; $i < 10; $i++) {
            $s->add('0.10');
        }
        $s->add('-0.30');
        $this->assertSame('0.70', $s->netProfit()); // floats would give 0.7000000000000001
        $this->assertSame('3.33', $s->profitFactor()); // 1.00 ÷ 0.30
    }

    public function test_report_metrics_and_drawdown_from_database(): void
    {
        $this->trade($this->exness, '120.00', '2026-11-02 10:00', ['risk_amount' => '60.00']);   // R 2.00
        $this->trade($this->xm, '-80.00', '2026-11-03 10:00', ['risk_amount' => '40.00']);       // R −2.00
        $this->trade($this->exness, '-40.00', '2026-11-03 15:00', ['risk_amount' => '40.00']);   // R −1.00
        $this->trade($this->xm, '200.00', '2026-12-01 09:00', ['risk_amount' => '100.00']);      // R 2.00
        // Open trades never count.
        $this->trade($this->exness, '0', '2026-12-02 10:00', ['status' => 'open', 'closed_at' => null, 'close_price' => null]);

        $r = $this->report();
        $m = $r['metrics'];

        $this->assertSame('USD', $r['currency']);
        $this->assertSame('1500.00', $r['starting_balance']); // 1000 + 500
        $this->assertSame(4, $m['total']);
        $this->assertSame('50.00', $m['win_rate']);
        $this->assertSame('320.00', $m['gross_profit']);
        $this->assertSame('120.00', $m['gross_loss']);
        $this->assertSame('200.00', $m['net_profit']);
        $this->assertSame('2.67', $m['profit_factor']);     // 320 ÷ 120
        $this->assertSame('0.25', $m['average_r']);         // (2 − 2 − 1 + 2) ÷ 4
        $this->assertSame('160.00', $m['average_win']);
        $this->assertSame('-60.00', $m['average_loss']);
        // Equity 1500 → 1620 (peak) → 1540 → 1500 → 1700; max DD 120 = 7.41 %
        $this->assertSame('120.00', $m['max_drawdown']);
        $this->assertSame('7.41', $m['max_drawdown_percent']);
        $this->assertSame('1700.00', $m['trading_equity']);
        $this->assertSame('1500.00', $r['current_equity']);

        $c = $r['charts'];
        $this->assertSame(['2026-11-02', '2026-11-03', '2026-12-01'], $c['equity']['labels']);
        $this->assertSame(['1620.00', '1500.00', '1700.00'], $c['equity']['values']);
        $this->assertSame(['120.00', '-120.00', '200.00'], $c['daily']['values']);
        $this->assertSame(['0.00', '-7.41', '0.00'], $c['drawdown']['values']);
        $this->assertSame(['2026-11', '2026-12'], $c['monthly']['labels']);
        $this->assertSame(['0.00', '200.00'], $c['monthly']['values']);
        $this->assertSame(['33.33', '100.00'], $c['win_rate']['values']);
        $this->assertSame([3, 1], $c['win_rate']['trades']);
    }

    public function test_group_charts_symbol_broker_session_direction_strategy(): void
    {
        $trend = TradingStrategy::factory()->create(['user_id' => $this->user->id, 'name' => 'Trend']);

        $this->trade($this->exness, '100.00', '2026-11-02 05:00', ['symbol' => 'XAUUSD', 'direction' => 'sell', 'trading_strategy_id' => $trend->id]); // opened 04:00 → Asia
        $this->trade($this->exness, '-30.00', '2026-11-02 10:00', ['symbol' => 'XAUUSD']); // opened 09:00 → London
        $this->trade($this->xm, '50.00', '2026-11-02 14:00', ['symbol' => 'EURUSD', 'trading_strategy_id' => $trend->id]); // opened 13:00 → overlap

        $c = $this->report()['charts'];

        $this->assertSame(['XAUUSD', 'EURUSD'], $c['symbol']['labels']);
        $this->assertSame(['70.00', '50.00'], $c['symbol']['values']);
        $this->assertSame([2, 1], $c['symbol']['trades']);
        $this->assertSame(['50.00', '100.00'], $c['symbol']['win_rate']);

        $this->assertEqualsCanonicalizing(['Exness', 'XM'], $c['broker']['labels']);

        $this->assertSame(['Asia', 'London', 'LDN/NY'], $c['session']['labels']);
        $this->assertSame(['100.00', '-30.00', '50.00'], $c['session']['values']);

        $this->assertSame(['Buy', 'Sell'], $c['direction']['labels']);
        $this->assertSame(['20.00', '100.00'], $c['direction']['values']);

        $this->assertSame(['Trend', 'No strategy'], $c['strategy']['labels']);
        $this->assertSame(['150.00', '-30.00'], $c['strategy']['values']);
    }

    public function test_many_symbols_fold_into_other(): void
    {
        foreach (range(1, 14) as $i) {
            $this->trade($this->exness, '10.00', '2026-11-02 10:00', ['symbol' => 'SYM'.str_pad((string) $i, 2, '0', STR_PAD_LEFT)]);
        }
        $this->trade($this->exness, '10.00', '2026-11-03 10:00', ['symbol' => 'SYM01']);

        $c = $this->report()['charts']['symbol'];
        $this->assertCount(12, $c['labels']);
        $this->assertSame('Other', end($c['labels']));
        $this->assertSame(3, end($c['trades'])); // 14 symbols − 11 shown
    }

    public function test_filters(): void
    {
        $london = TradingStrategy::factory()->create(['user_id' => $this->user->id, 'name' => 'London']);
        $this->trade($this->exness, '100.00', '2026-11-02 10:00', ['symbol' => 'XAUUSD', 'trading_strategy_id' => $london->id]);
        $this->trade($this->exness, '-20.00', '2026-11-10 20:00', ['symbol' => 'EURUSD']); // opened 19:00 → New York
        $this->trade($this->xm, '40.00', '2026-11-20 10:00', ['symbol' => 'XAUUSD']);

        $net = fn (array $f) => $this->report($f)['metrics']['net_profit'];

        $this->assertSame('80.00', $net(['brokerId' => $this->exness->broker_id]));
        $this->assertSame('40.00', $net(['account' => $this->xm->public_id]));
        $this->assertSame('140.00', $net(['symbol' => 'XAUUSD']));
        $this->assertSame('100.00', $net(['strategy' => $london->public_id]));
        $this->assertSame('-20.00', $net(['session' => MarketSession::NewYork->value]));
        $this->assertSame('20.00', $net(['from' => '2026-11-05']));
        $this->assertSame('80.00', $net(['to' => '2026-11-10']));
        $this->assertSame('-20.00', $net(['from' => '2026-11-10', 'to' => '2026-11-10']));
    }

    public function test_date_range_starts_equity_from_prior_results(): void
    {
        $this->trade($this->exness, '100.00', '2026-11-02 10:00');
        $this->trade($this->exness, '-50.00', '2026-11-10 10:00');

        $r = $this->report(['from' => '2026-11-05']);
        // 1500 starting + 100 closed before the range
        $this->assertSame('1600.00', $r['starting_balance']);
        $this->assertSame(['1550.00'], $r['charts']['equity']['values']);
        $this->assertSame('50.00', $r['metrics']['max_drawdown']);
    }

    public function test_dates_use_the_users_timezone(): void
    {
        $this->user->update(['timezone' => 'Asia/Dhaka']); // UTC+6
        $this->trade($this->exness, '10.00', '2026-11-02 20:00'); // 03 Nov 02:00 in Dhaka

        $r = $this->report(['from' => '2026-11-03', 'to' => '2026-11-03']);
        $this->assertSame(1, $r['metrics']['total']);
        $this->assertSame(['2026-11-03'], $r['charts']['daily']['labels']);
    }

    public function test_currencies_are_never_mixed(): void
    {
        $eur = $this->account('exness', 'Exness EUR', '2000.00', 'EUR');
        $this->trade($this->exness, '100.00', '2026-11-02 10:00');
        $this->trade($eur, '70.00', '2026-11-02 11:00');

        $usd = $this->report();
        $this->assertSame('USD', $usd['currency']);
        $this->assertSame(['EUR', 'USD'], $usd['currencies']);
        $this->assertSame('100.00', $usd['metrics']['net_profit']);

        $eurReport = $this->report(['currency' => 'EUR']);
        $this->assertSame('70.00', $eurReport['metrics']['net_profit']);
        $this->assertSame('2000.00', $eurReport['starting_balance']);
    }

    public function test_broker_comparison_exness_vs_xm(): void
    {
        $this->trade($this->exness, '100.00', '2026-11-02 10:00');
        $this->trade($this->exness, '-50.00', '2026-11-03 10:00');
        $this->trade($this->xm, '30.00', '2026-11-02 10:00');

        // The broker filter does not hide the other broker from the comparison.
        $rows = collect($this->report(['brokerId' => $this->xm->broker_id])['broker_comparison'])->keyBy('broker');

        $this->assertSame(2, $rows['Exness']['total']);
        $this->assertSame('50.00', $rows['Exness']['net_profit']);
        $this->assertSame('2.00', $rows['Exness']['profit_factor']);
        $this->assertSame('50.00', $rows['Exness']['max_drawdown']); // 1100 → 1050
        $this->assertSame(1, $rows['XM']['total']);
        $this->assertSame('100.00', $rows['XM']['win_rate']);
        $this->assertNull($rows['XM']['profit_factor']);
    }

    public function test_other_users_trades_are_never_included(): void
    {
        $other = User::factory()->create();
        $foreign = $this->account('exness', 'Foreign', '9999.00', 'USD', $other);
        $this->trade($foreign, '5000.00', '2026-11-02 10:00');
        $this->trade($this->exness, '10.00', '2026-11-02 10:00');

        $r = $this->report(['account' => $foreign->public_id]);
        $this->assertSame(0, $r['metrics']['total']);

        $r = $this->report();
        $this->assertSame('10.00', $r['metrics']['net_profit']);
        $this->assertSame('1500.00', $r['starting_balance']);
    }

    public function test_dashboard_page_renders_metrics_and_charts(): void
    {
        $this->trade($this->exness, '120.00', '2026-11-02 10:00');
        $this->trade($this->xm, '-20.00', '2026-11-03 10:00');

        $component = Livewire::actingAs($this->user)->test(Dashboard::class)
            ->assertSee('+$100.00')
            ->assertSee('Broker comparison')
            ->assertSeeHtml('data-chart="line"');

        $this->assertSame(10, substr_count($component->html(), 'data-chart="'));

        $component->set('broker', (string) $this->xm->broker_id)->assertSee('−$20.00');
        $component->call('clearFilters')->assertSet('broker', '');
    }
}
