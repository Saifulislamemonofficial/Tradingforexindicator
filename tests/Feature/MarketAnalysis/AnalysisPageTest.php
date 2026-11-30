<?php

namespace Tests\Feature\MarketAnalysis;

use App\Enums\Timeframe;
use App\Livewire\Pages\Analysis\Index;
use App\Livewire\Pages\Journal\Create;
use App\Models\Broker;
use App\Models\MarketCandle;
use App\Models\TradingAccount;
use App\Models\User;
use App\Services\MarketAnalysis\MarketDataService;
use Database\Seeders\BrokerSeeder;
use Database\Seeders\InstrumentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Tests\Support\CandleFixtures;
use Tests\TestCase;

class AnalysisPageTest extends TestCase
{
    use CandleFixtures, RefreshDatabase;

    private User $user;

    private TradingAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([BrokerSeeder::class, InstrumentSeeder::class]);
        $this->user = User::factory()->create(['timezone' => 'UTC']);
        $this->account = TradingAccount::factory()->create([
            'user_id' => $this->user->id, 'broker_id' => Broker::where('slug', 'exness')->value('id'),
            'platform' => 'mt5', 'connector' => 'mt5', 'currency' => 'USD', 'name' => 'Exness Pro',
            'initial_balance' => '5000.00', 'current_balance' => '5000.00',
        ]);
    }

    private function storeFixture(User $user, string $fixture, string $symbol): void
    {
        app(MarketDataService::class)->store($user->id, null, $symbol, Timeframe::H1, $this->fixtureBars($fixture), 'csv');
    }

    public function test_guests_are_redirected_and_the_page_is_in_the_menu(): void
    {
        $this->get('/analysis')->assertRedirect('/login');

        $this->actingAs($this->user)->get('/analysis')
            ->assertOk()
            ->assertSee('Market Analysis')
            ->assertSee('Ideas, not signals')
            ->assertSee('No price data yet')
            ->assertSee(route('analysis.index'), false);
    }

    public function test_it_shows_levels_breakouts_retests_and_an_idea_with_reasons(): void
    {
        $this->storeFixture($this->user, 'xauusd_h1_failed_breakdown_bounce', 'XAUUSDm');
        $this->actingAs($this->user);

        Livewire::test(Index::class)
            ->assertSet('symbol', 'XAUUSDM')
            ->assertSet('timeframe', 'H1')
            ->assertSee('1999.80')
            ->assertSee('2029.47')
            ->assertSee('Failed breakout')
            ->assertSee('Downtrend')
            ->assertSee('Level bounce')
            ->assertSee('3 of 4 checks')
            ->assertSee('this buy goes against the trend')
            ->assertSee('This level had 1 failed breakout(s)')
            ->assertSee('TradePilot never places or changes orders');
    }

    public function test_planning_an_idea_sizes_the_position_from_the_account_and_risk_rule(): void
    {
        $this->storeFixture($this->user, 'xauusd_h1_failed_breakdown_bounce', 'XAUUSDm');
        $this->user->riskSettings()->whereNull('trading_account_id')->delete();
        $this->user->riskSettings()->create(['max_risk_per_trade_percent' => '2.00', 'min_risk_reward_ratio' => '1.50']);
        $this->actingAs($this->user);

        // Gold: 5000 × 2% = 100 USD; stop 3.33 × 100 = 333 per lot → 0.30 lots.
        Livewire::test(Index::class)
            ->assertSet('riskPercent', '2')
            ->assertSet('balance', '5000.00')
            ->call('useSetup', 0)
            ->assertSet('direction', 'buy')
            ->assertSet('entry', '2001.6')
            ->assertSet('stopLoss', '1998.27')
            ->assertSet('takeProfit', '2028.7')
            ->assertSeeHtml('data-lots>0.30</dd>')
            ->assertSee('99.90 USD')
            ->assertSee('813.00 USD')
            ->assertSee('1:8.14')
            ->assertSee(route('journal.create', ['symbol' => 'XAUUSDM', 'direction' => 'buy', 'open_price' => '2001.6', 'stop_loss' => '1998.27', 'take_profit' => '2028.7', 'volume' => '0.30']));
    }

    public function test_level_buttons_fill_the_planner_and_reject_bad_input(): void
    {
        $this->storeFixture($this->user, 'xauusd_h1_failed_breakdown_bounce', 'XAUUSD');
        $this->actingAs($this->user);

        Livewire::test(Index::class)
            ->call('setPlanPrice', 'stopLoss', '1998.27')
            ->assertSet('stopLoss', '1998.27')
            ->call('setPlanPrice', 'balance', '1')
            ->assertSet('balance', '5000.00')
            ->call('setPlanPrice', 'entry', '1;drop')
            ->assertSet('entry', '')
            ->call('useLastPrice')
            ->assertSet('entry', '2001.6');
    }

    public function test_symbols_without_an_instrument_spec_ask_for_one(): void
    {
        $this->storeFixture($this->user, 'eurusd_h1_breakout_retest', 'WEIRDSYM');
        $this->actingAs($this->user);

        Livewire::test(Index::class)->set('entry', '1.1')->set('stopLoss', '1.09')
            ->assertSee('Add a contract spec for WEIRDSYM');
    }

    public function test_other_users_price_data_is_never_shown(): void
    {
        $other = User::factory()->create();
        $this->storeFixture($other, 'eurusd_h1_breakout_retest', 'EURUSD');
        $this->actingAs($this->user);

        Livewire::test(Index::class)->assertSee('No price data yet');
        Livewire::withQueryParams(['symbol' => 'EURUSD', 'tf' => 'H1'])->test(Index::class)
            ->assertDontSee('1.10013')->assertSee('No price data yet');
    }

    public function test_csv_upload_imports_candles(): void
    {
        $this->actingAs($this->user);
        $csv = file_get_contents(base_path('tests/Fixtures/candles/eurusd_h1_breakout_retest.csv'));

        Livewire::test(Index::class)
            ->set('csvFile', UploadedFile::fake()->createWithContent('eurusd.csv', $csv))
            ->set('csvSymbol', 'eurusd')
            ->set('csvTimeframe', 'H1')
            ->set('csvOffsetHours', '0')
            ->call('importCsv')
            ->assertHasNoErrors()
            ->assertSet('symbol', 'EURUSD')
            ->assertSee('1.10013');

        $this->assertSame(120, MarketCandle::query()->ownedBy($this->user)->count());
        $this->assertSame('csv', MarketCandle::query()->ownedBy($this->user)->value('source'));
    }

    public function test_csv_upload_validates_the_file(): void
    {
        $this->actingAs($this->user);

        Livewire::test(Index::class)
            ->set('csvFile', UploadedFile::fake()->createWithContent('bad.csv', "a,b,c\n1,2,3\n"))
            ->set('csvSymbol', 'EURUSD')
            ->call('importCsv')
            ->assertHasErrors('csvFile');

        Livewire::test(Index::class)
            ->set('csvFile', UploadedFile::fake()->createWithContent('ok.csv', "time,open,high,low,close\n1795168800,1,2,0.5,1\n"))
            ->set('csvSymbol', 'BAD SYMBOL')
            ->call('importCsv')
            ->assertHasErrors('csvSymbol');

        $this->assertSame(0, MarketCandle::query()->ownedBy($this->user)->count());
    }

    public function test_watchlist_is_saved_on_the_mt5_account(): void
    {
        $this->actingAs($this->user);

        Livewire::test(Index::class)
            ->assertSet('watchAccountId', $this->account->id)
            ->set('watchSymbols', 'xauusdm, EURUSDm  xauusdm')
            ->set('watchTimeframes', ['H1', 'D1', 'H7'])
            ->call('saveWatchlist')
            ->assertHasNoErrors()
            ->assertSet('watchSymbols', 'XAUUSDM, EURUSDM');

        $this->assertSame(['symbols' => ['XAUUSDM', 'EURUSDM'], 'timeframes' => ['H1', 'D1']], $this->account->fresh()->market_watchlist);

        Livewire::test(Index::class)->set('watchSymbols', 'BAD!SYM')->call('saveWatchlist')->assertHasErrors('watchSymbols');
    }

    public function test_watchlist_cannot_target_another_users_account(): void
    {
        $other = User::factory()->create();
        $foreign = TradingAccount::factory()->create(['user_id' => $other->id, 'platform' => 'mt5', 'connector' => 'mt5', 'broker_id' => Broker::where('slug', 'exness')->value('id')]);
        $this->actingAs($this->user);

        Livewire::test(Index::class)->set('watchAccountId', $foreign->id)->set('watchSymbols', 'XAUUSD')->call('saveWatchlist')->assertHasErrors('watchAccountId');
        $this->assertNull($foreign->fresh()->market_watchlist);
    }

    public function test_deleting_a_series_removes_only_that_series(): void
    {
        $this->storeFixture($this->user, 'eurusd_h1_breakout_retest', 'EURUSD');
        $this->storeFixture($this->user, 'xauusd_h1_failed_breakdown_bounce', 'XAUUSD');
        $this->actingAs($this->user);

        Livewire::withQueryParams(['symbol' => 'EURUSD', 'tf' => 'H1'])->test(Index::class)->call('deleteSeries');

        $this->assertSame(['XAUUSD'], MarketCandle::query()->ownedBy($this->user)->distinct()->pluck('symbol')->all());
    }

    public function test_record_in_journal_link_prefills_an_open_trade(): void
    {
        $this->actingAs($this->user);

        Livewire::withQueryParams(['symbol' => 'xauusdm', 'direction' => 'sell', 'open_price' => '2001.6', 'stop_loss' => '2010.5', 'take_profit' => 'x<script>', 'volume' => '0.30'])
            ->test(Create::class)
            ->assertSet('form.symbol', 'XAUUSDM')
            ->assertSet('form.direction', 'sell')
            ->assertSet('form.status', 'open')
            ->assertSet('form.open_price', '2001.6')
            ->assertSet('form.stop_loss', '2010.5')
            ->assertSet('form.take_profit', '')
            ->assertSet('form.volume', '0.30');
    }
}
