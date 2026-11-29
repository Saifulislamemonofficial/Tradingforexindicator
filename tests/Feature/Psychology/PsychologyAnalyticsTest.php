<?php

namespace Tests\Feature\Psychology;

use App\Models\Broker;
use App\Models\Trade;
use App\Models\TradingAccount;
use App\Models\User;
use App\Services\Analytics\PerformanceAnalytics;
use App\Services\Analytics\PerformanceFilters;
use App\Services\Analytics\PsychologyAnalytics;
use Carbon\CarbonImmutable;
use Database\Seeders\BrokerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Expected numbers are worked out by hand in the comments.
 */
class PsychologyAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private TradingAccount $account;

    private PsychologyAnalytics $analytics;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(BrokerSeeder::class);
        $this->analytics = new PsychologyAnalytics(new PerformanceAnalytics);
        $this->user = User::factory()->create(['timezone' => 'UTC', 'base_currency' => 'USD']);
        $this->account = $this->account($this->user, 'USD');
    }

    private function account(User $user, string $currency): TradingAccount
    {
        return TradingAccount::factory()->create([
            'user_id' => $user->id,
            'broker_id' => Broker::where('slug', 'exness')->value('id'),
            'currency' => $currency,
            'initial_balance' => '1000.00',
        ]);
    }

    private function trade(string $net, string $closedAt, array $attributes = [], ?TradingAccount $account = null): Trade
    {
        $account ??= $this->account;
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
            'emotion' => null,
            'rating' => null,
        ], $attributes));
    }

    private function report(array $filters = []): array
    {
        return $this->analytics->report($this->user, new PerformanceFilters(...$filters));
    }

    private function row(array $rows, string $key): array
    {
        return collect($rows)->firstWhere('key', $key) ?? $this->fail("No row {$key}");
    }

    private function seedJournal(): void
    {
        // A: +100, calm, confidence 8, followed plan, no mistakes, rating 5
        $this->trade('100.00', '2026-11-02 10:00', ['emotion' => 'calm', 'emotion_after' => 'confident', 'confidence' => 8, 'followed_plan' => true, 'mistake_tags' => null, 'rating' => 5]);
        // B: -50, greedy, confidence 9, broke plan, fomo + oversized
        $this->trade('-50.00', '2026-11-03 10:00', ['emotion' => 'greedy', 'emotion_after' => 'frustrated', 'confidence' => 9, 'followed_plan' => false, 'mistake_tags' => ['fomo', 'oversized']]);
        // C: -30, greedy, confidence 4, broke plan, fomo
        $this->trade('-30.00', '2026-11-04 10:00', ['emotion' => 'greedy', 'confidence' => 4, 'followed_plan' => false, 'mistake_tags' => ['fomo']]);
        // D: +60, calm, confidence 2, followed plan, early exit
        $this->trade('60.00', '2026-11-05 10:00', ['emotion' => 'calm', 'confidence' => 2, 'followed_plan' => true, 'mistake_tags' => ['early_exit']]);
        // E: +40, nothing journaled
        $this->trade('40.00', '2026-11-06 10:00');
    }

    public function test_coverage_plan_adherence_and_confidence(): void
    {
        $this->seedJournal();
        $m = $this->report()['metrics'];

        $this->assertSame(5, $m['total']);
        $this->assertSame('120.00', $m['net_profit']);       // 100 - 50 - 30 + 60 + 40
        $this->assertSame(4, $m['journaled']);
        $this->assertSame('80.0', $m['coverage']);          // 4 / 5
        $this->assertSame(4, $m['plan_answered']);
        $this->assertSame('50.0', $m['plan_adherence']);    // A, D followed of 4
        $this->assertSame('5.0', $m['avg_confidence_win']); // (8 + 2) / 2
        $this->assertSame('6.5', $m['avg_confidence_loss']); // (9 + 4) / 2
        $this->assertSame(3, $m['mistake_trades']);          // B, C, D
        $this->assertSame('-20.00', $m['mistake_net']);      // -50 - 30 + 60
        $this->assertSame('FOMO entry', $m['top_mistake']['label']); // 2 trades
    }

    public function test_groups_by_emotion_plan_confidence_and_rating(): void
    {
        $this->seedJournal();
        $g = $this->report()['groups'];

        // Emotions in catalogue order (calm before greedy); unrecorded trade E excluded.
        $this->assertSame(['calm', 'greedy'], array_column($g['emotion'], 'key'));
        $calm = $this->row($g['emotion'], 'calm');
        $this->assertSame([2, '100.00', '160.00', null, '1.60'], [$calm['total'], $calm['win_rate'], $calm['net_profit'], $calm['profit_factor'], $calm['average_r']]); // R: 2.00 and 1.20
        $greedy = $this->row($g['emotion'], 'greedy');
        $this->assertSame([2, '0.00', '-80.00', '-0.80'], [$greedy['total'], $greedy['win_rate'], $greedy['net_profit'], $greedy['average_r']]);

        $this->assertSame(['confident', 'frustrated'], array_column($g['emotion_after'], 'key'));

        $this->assertSame(['followed', 'broken'], array_column($g['plan'], 'key'));
        $this->assertSame('160.00', $this->row($g['plan'], 'followed')['net_profit']);
        $this->assertSame('-80.00', $this->row($g['plan'], 'broken')['net_profit']);

        // Bands: low = D (2), medium = C (4), high = A (8) + B (9)
        $this->assertSame(['low', 'medium', 'high'], array_column($g['confidence'], 'key'));
        $high = $this->row($g['confidence'], 'high');
        $this->assertSame([2, '50.00', '50.00', '2.00'], [$high['total'], $high['win_rate'], $high['net_profit'], $high['profit_factor']]); // 100 / 50

        $this->assertSame(['5'], array_column($g['rating'], 'key'));
        $this->assertSame('★★★★★', $g['rating'][0]['label']);

        // Journaled only: without = A (+100), with = B, C, D (-20)
        $this->assertSame('100.00', $this->row($g['mistake_free'], 'without')['net_profit']);
        $this->assertSame('-20.00', $this->row($g['mistake_free'], 'with')['net_profit']);
    }

    public function test_mistakes_count_per_tag_and_sort_costliest_first(): void
    {
        $this->seedJournal();
        $mistakes = $this->report()['groups']['mistake'];

        // fomo: B + C = -80 ; oversized: B = -50 ; early exit: D = +60
        $this->assertSame(['fomo', 'oversized', 'early_exit'], array_column($mistakes, 'key'));
        $this->assertSame([2, 1, 1], array_column($mistakes, 'total'));
        $this->assertSame(['-80.00', '-50.00', '60.00'], array_column($mistakes, 'net_profit'));
        $this->assertSame('Exited too early', $mistakes[2]['label']);
    }

    public function test_empty_selection_returns_nulls_not_zeros(): void
    {
        $r = $this->report();

        $this->assertSame(0, $r['metrics']['total']);
        $this->assertNull($r['metrics']['coverage']);
        $this->assertNull($r['metrics']['plan_adherence']);
        $this->assertNull($r['metrics']['avg_confidence_win']);
        $this->assertNull($r['metrics']['mistake_net']);
        $this->assertNull($r['metrics']['top_mistake']);
        $this->assertSame([], $r['groups']['emotion']);
        $this->assertSame([], $r['groups']['mistake']);
    }

    public function test_breakeven_trades_are_left_out_of_confidence_averages(): void
    {
        $this->trade('0.00', '2026-11-02 10:00', ['confidence' => 10]);
        $this->trade('25.00', '2026-11-03 10:00', ['confidence' => 6]);

        $m = $this->report()['metrics'];
        $this->assertSame('6.0', $m['avg_confidence_win']);
        $this->assertNull($m['avg_confidence_loss']);
    }

    public function test_filters_open_trades_currencies_and_other_users_are_respected(): void
    {
        $this->seedJournal();
        // Open trade: never counted
        $this->trade('500.00', '2026-11-07 10:00', ['status' => 'open', 'closed_at' => null, 'emotion' => 'calm']);
        // EUR account: separate currency
        $eur = $this->account($this->user, 'EUR');
        $this->trade('70.00', '2026-11-07 10:00', ['emotion' => 'calm'], $eur);
        // Another user's trade
        $other = User::factory()->create();
        $this->trade('999.00', '2026-11-07 10:00', ['emotion' => 'calm'], $this->account($other, 'USD'));

        $this->assertSame(5, $this->report()['metrics']['total']);
        $this->assertSame('160.00', $this->row($this->report()['groups']['emotion'], 'calm')['net_profit']);

        $eurReport = $this->report(['currency' => 'EUR']);
        $this->assertSame('EUR', $eurReport['currency']);
        $this->assertSame(['EUR', 'USD'], $eurReport['currencies']);
        $this->assertSame('70.00', $eurReport['groups']['emotion'][0]['net_profit']);

        // Date range: 3–4 Nov → B and C only
        $ranged = $this->report(['from' => '2026-11-03', 'to' => '2026-11-04']);
        $this->assertSame(2, $ranged['metrics']['total']);
        $this->assertSame(['greedy'], array_column($ranged['groups']['emotion'], 'key'));
    }

    public function test_psychology_page_renders_statistics_and_review_queue(): void
    {
        $this->seedJournal();
        $this->trade('15.00', '2026-11-08 10:00', ['symbol' => 'GBPJPY', 'lessons_learned' => 'Wait for the candle close.']);

        $this->get('/psychology')->assertRedirect('/login');
        $this->actingAs($this->user)->get('/psychology')
            ->assertOk()
            ->assertSee('Psychology')
            ->assertSee('Plan adherence')
            ->assertSee('50.0%')
            ->assertSee('FOMO entry')
            ->assertSee('Wait for the candle close.')
            ->assertSee('data-to-review', false)
            ->assertSee('GBPJPY');
    }

    public function test_psychology_page_empty_state(): void
    {
        $this->actingAs($this->user)->get('/psychology')
            ->assertOk()
            ->assertSee('No psychology data in this selection');
    }
}
