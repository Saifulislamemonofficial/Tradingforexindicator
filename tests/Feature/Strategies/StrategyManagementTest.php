<?php

namespace Tests\Feature\Strategies;

use App\Livewire\Pages\Journal\Create as JournalCreate;
use App\Livewire\Pages\Strategies\Create;
use App\Livewire\Pages\Strategies\Edit;
use App\Livewire\Pages\Strategies\Index;
use App\Models\ActivityLog;
use App\Models\Broker;
use App\Models\Subscription;
use App\Models\Trade;
use App\Models\TradingAccount;
use App\Models\TradingStrategy;
use App\Models\User;
use App\Services\Analytics\PerformanceAnalytics;
use App\Services\Analytics\PerformanceFilters;
use App\Services\Analytics\StrategyAnalytics;
use Carbon\CarbonImmutable;
use Database\Seeders\BrokerSeeder;
use Database\Seeders\InstrumentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class StrategyManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private TradingAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([BrokerSeeder::class, InstrumentSeeder::class]);
        $this->user = User::factory()->create(['timezone' => 'UTC', 'base_currency' => 'USD']);
        Subscription::factory()->create(['user_id' => $this->user->id]);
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

    private function strategy(string $name, array $attributes = [], ?User $user = null): TradingStrategy
    {
        return TradingStrategy::factory()->create(array_merge(['user_id' => ($user ?? $this->user)->id, 'name' => $name], $attributes));
    }

    private function trade(?TradingStrategy $strategy, string $net, string $closedAt, ?string $risk = '50.00', ?TradingAccount $account = null): Trade
    {
        $account ??= $this->account;
        $closed = CarbonImmutable::parse($closedAt, 'UTC');

        return Trade::factory()->create([
            'user_id' => $account->user_id,
            'trading_account_id' => $account->id,
            'trading_strategy_id' => $strategy?->id,
            'symbol' => 'EURUSD',
            'direction' => 'buy',
            'status' => 'closed',
            'opened_at' => $closed->subHour(),
            'closed_at' => $closed,
            'profit' => $net,
            'commission' => '0',
            'swap' => '0',
            'risk_amount' => $risk,
        ]);
    }

    private function summary(array $filters = []): array
    {
        return (new StrategyAnalytics(new PerformanceAnalytics))->summary($this->user, new PerformanceFilters(...$filters));
    }

    private function row(array $summary, string $name): array
    {
        return collect($summary['rows'])->firstWhere('name', $name) ?? $this->fail("No row {$name}");
    }

    public function test_strategy_wise_metrics_are_calculated_by_hand(): void
    {
        $breakout = $this->strategy('London Breakout');
        $pullback = $this->strategy('Gold Pullback');
        $this->strategy('Unused Idea');

        // Breakout: +120 (2.40R), -40 (-0.80R), +80 (1.60R), 0 (0R)
        $this->trade($breakout, '120.00', '2026-11-02 10:00');
        $this->trade($breakout, '-40.00', '2026-11-03 10:00');
        $this->trade($breakout, '80.00', '2026-11-04 10:00');
        $this->trade($breakout, '0.00', '2026-11-05 10:00');
        // Pullback: -25.50, -10.25, no risk recorded on the second one
        $this->trade($pullback, '-25.50', '2026-11-02 12:00');
        $this->trade($pullback, '-10.25', '2026-11-03 12:00', null);
        // No strategy: +33.33
        $this->trade(null, '33.33', '2026-11-04 12:00');

        $s = $this->summary();
        $this->assertSame(7, $s['total']);

        $b = $this->row($s, 'London Breakout');
        $this->assertSame(4, $b['total']);
        $this->assertSame('50.00', $b['win_rate']);       // 2 wins of 4 (breakeven counts as a trade)
        $this->assertSame('5.00', $b['profit_factor']);   // 200 / 40
        $this->assertSame('160.00', $b['net_profit']);
        $this->assertSame('0.80', $b['average_r']);       // (2.40 - 0.80 + 1.60 + 0) / 4

        $p = $this->row($s, 'Gold Pullback');
        $this->assertSame('0.00', $p['win_rate']);
        $this->assertSame('0.00', $p['profit_factor']);   // 0 / 35.75
        $this->assertSame('-35.75', $p['net_profit']);
        $this->assertSame('-0.51', $p['average_r']);      // only the trade with risk: -25.50 / 50
        $this->assertSame(2, $p['losses']);

        $unused = $this->row($s, 'Unused Idea');
        $this->assertSame(0, $unused['total']);
        $this->assertNull($unused['win_rate']);
        $this->assertNull($unused['profit_factor']);
        $this->assertNull($unused['average_r']);

        $none = $this->row($s, 'No strategy');
        $this->assertNull($none['strategy']);
        $this->assertSame('33.33', $none['net_profit']);
        $this->assertNull($none['profit_factor']);        // no losses
        $this->assertSame('No strategy', end($s['rows'])['name']);
    }

    public function test_summary_respects_dates_currency_and_tenancy(): void
    {
        $breakout = $this->strategy('London Breakout');
        $this->trade($breakout, '100.00', '2026-10-30 10:00');
        $this->trade($breakout, '-20.00', '2026-11-03 10:00');
        $this->trade($breakout, '55.00', '2026-11-03 11:00', account: $this->account($this->user, 'EUR'));

        $other = User::factory()->create();
        $theirs = $this->strategy('London Breakout', user: $other);
        $this->trade($theirs, '999.00', '2026-11-03 10:00', account: $this->account($other, 'USD'));

        $this->assertSame('80.00', $this->row($this->summary(), 'London Breakout')['net_profit']);
        $this->assertSame('-20.00', $this->row($this->summary(['from' => '2026-11-01']), 'London Breakout')['net_profit']);
        $eur = $this->summary(['currency' => 'EUR']);
        $this->assertSame('55.00', $this->row($eur, 'London Breakout')['net_profit']);
        $this->assertCount(1, $this->summary()['rows']);
    }

    public function test_deleted_strategy_keeps_its_trades_in_statistics(): void
    {
        $gone = $this->strategy('Old Scalp');
        $this->trade($gone, '42.00', '2026-11-03 10:00');
        $gone->delete();
        $this->strategy('Never Traded')->delete();

        $s = $this->summary();
        $row = $this->row($s, 'Old Scalp');
        $this->assertTrue($row['strategy']->trashed());
        $this->assertSame('42.00', $row['net_profit']);
        $this->assertNull(collect($s['rows'])->firstWhere('name', 'Never Traded'));
    }

    public function test_create_edit_and_validate_strategy(): void
    {
        $this->actingAs($this->user);

        Livewire::test(Create::class)
            ->set('form.name', '  NY Reversal ')
            ->set('form.timeframe', 'M5')
            ->set('form.symbols', 'usdjpy, BTCUSD, usdjpy, bad symbol!')
            ->set('form.entry_rules', 'Rejection at daily level.')
            ->set('form.risk_rules', '1% per trade.')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();

        $strategy = TradingStrategy::query()->where('name', 'NY Reversal')->firstOrFail();
        $this->assertSame($this->user->id, $strategy->user_id);
        $this->assertSame(['USDJPY', 'BTCUSD'], $strategy->symbols);
        $this->assertSame('1% per trade.', $strategy->risk_rules);
        $this->assertTrue(ActivityLog::query()->where('event', 'strategy.created')->exists());

        Livewire::test(Create::class)->set('form.name', 'NY Reversal')->call('save')->assertHasErrors(['form.name']);
        Livewire::test(Create::class)->set('form.name', '')->call('save')->assertHasErrors(['form.name' => 'required']);
        Livewire::test(Create::class)->set('form.name', 'X')->set('form.timeframe', 'M7')->call('save')->assertHasErrors(['form.timeframe']);

        Livewire::test(Edit::class, ['strategy' => $strategy])
            ->assertSet('form.symbols', 'USDJPY, BTCUSD')
            ->set('form.name', 'NY Reversal v2')
            ->set('form.is_active', false)
            ->call('save')
            ->assertHasNoErrors();
        $this->assertSame('NY Reversal v2', $strategy->fresh()->name);
        $this->assertFalse($strategy->fresh()->is_active);
    }

    public function test_archive_delete_and_restore(): void
    {
        $this->actingAs($this->user);
        $strategy = $this->strategy('London Breakout');
        $trade = $this->trade($strategy, '10.00', '2026-11-03 10:00');

        Livewire::test(Index::class)->call('toggleActive', $strategy->public_id);
        $this->assertFalse($strategy->fresh()->is_active);

        Livewire::test(Index::class)->call('delete', $strategy->public_id)->assertSee('Deleted strategies');
        $this->assertSoftDeleted($strategy);
        $this->assertSame($strategy->id, $trade->fresh()->trading_strategy_id);

        // The name stays reserved until restored.
        Livewire::test(Create::class)->set('form.name', 'London Breakout')->call('save')
            ->assertHasErrors(['form.name']);

        Livewire::test(Index::class)->call('restore', $strategy->public_id);
        $this->assertNotSoftDeleted($strategy);
    }

    public function test_journal_inline_strategy_restores_a_deleted_one_with_the_same_name(): void
    {
        $this->actingAs($this->user);
        $old = $this->strategy('London Breakout');
        $old->delete();

        Livewire::test(JournalCreate::class)
            ->set('form.trading_account_id', $this->account->id)
            ->set('form.symbol', 'EURUSD')
            ->set('form.direction', 'buy')
            ->set('form.status', 'closed')
            ->set('form.opened_at', '2026-11-20T09:00')
            ->set('form.closed_at', '2026-11-20T10:00')
            ->set('form.open_price', '1.10000')
            ->set('form.close_price', '1.10100')
            ->set('form.volume', '0.10')
            ->set('form.new_strategy', 'London Breakout')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertNotSoftDeleted($old);
        $this->assertSame($old->id, Trade::query()->latest('id')->value('trading_strategy_id'));
        $this->assertSame(1, TradingStrategy::query()->withTrashed()->where('name', 'London Breakout')->count());
    }

    public function test_archived_strategies_are_hidden_when_journaling_but_kept_on_existing_trades(): void
    {
        $this->actingAs($this->user);
        $this->strategy('Active One');
        $archived = $this->strategy('Archived One', ['is_active' => false]);

        Livewire::test(JournalCreate::class)->assertSee('Active One')->assertDontSee('Archived One');

        $trade = $this->trade($archived, '5.00', '2026-11-03 10:00');
        $this->get(route('journal.review', $trade))->assertOk()->assertSee('Archived One (archived)');
    }

    public function test_pages_render_and_other_users_are_forbidden(): void
    {
        $strategy = $this->strategy('London Breakout', ['entry_rules' => 'Break of the Asian range.']);
        $this->trade($strategy, '120.00', '2026-11-02 10:00');
        $this->trade($strategy, '-40.00', '2026-11-03 10:00');

        $this->get('/strategies')->assertRedirect('/login');

        $this->actingAs($this->user);
        $this->get('/strategies')->assertOk()->assertSee('London Breakout')->assertSee('3.00')->assertSee('data-strategy-metrics', false);
        $this->get('/strategies/create')->assertOk();
        $this->get(route('strategies.show', $strategy))->assertOk()
            ->assertSee('Break of the Asian range.')
            ->assertSee('Profit factor')
            ->assertSee('+$80.00');
        $this->get(route('strategies.edit', $strategy))->assertOk();

        $theirs = $this->strategy('Secret', user: User::factory()->create());
        $this->get(route('strategies.show', $theirs))->assertNotFound();
        $this->get(route('strategies.edit', $theirs))->assertNotFound();
        $this->assertNotNull($theirs->fresh());
    }

    public function test_empty_strategy_list(): void
    {
        $this->actingAs($this->user)->get('/strategies')->assertOk()->assertSee('No strategies yet');
    }
}
