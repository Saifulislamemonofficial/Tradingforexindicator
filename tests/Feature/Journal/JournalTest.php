<?php

namespace Tests\Feature\Journal;

use App\Enums\AssetClass;
use App\Enums\TradeSource;
use App\Enums\TradeStatus;
use App\Livewire\Pages\Instruments\Index as InstrumentsIndex;
use App\Livewire\Pages\Journal\Create;
use App\Livewire\Pages\Journal\Edit;
use App\Livewire\Pages\Journal\Index;
use App\Livewire\Pages\Journal\Show;
use App\Models\ActivityLog;
use App\Models\Instrument;
use App\Models\Subscription;
use App\Models\Trade;
use App\Models\TradeScreenshot;
use App\Models\TradingAccount;
use App\Models\TradingStrategy;
use App\Models\User;
use Database\Seeders\BrokerSeeder;
use Database\Seeders\InstrumentSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class JournalTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private TradingAccount $account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([BrokerSeeder::class, InstrumentSeeder::class]);
        $this->user = User::factory()->create(['timezone' => 'UTC']);
        Subscription::factory()->create(['user_id' => $this->user->id]);
        $this->account = TradingAccount::factory()->create(['user_id' => $this->user->id, 'currency' => 'USD', 'name' => 'Exness Gold']);
    }

    private function fill($component, array $overrides = [])
    {
        $values = array_merge([
            'trading_account_id' => $this->account->id,
            'symbol' => 'XAUUSD',
            'direction' => 'buy',
            'status' => 'closed',
            'opened_at' => '2026-11-20T09:15',
            'closed_at' => '2026-11-20T11:40',
            'open_price' => '2650.00',
            'close_price' => '2662.50',
            'stop_loss' => '2645.00',
            'take_profit' => '2665.00',
            'volume' => '0.20',
            'commission' => '-1.40',
            'swap' => '0',
        ], $overrides);

        foreach ($values as $key => $value) {
            $component->set("form.{$key}", $value);
        }

        return $component;
    }

    private function trade(array $attributes = []): Trade
    {
        return Trade::factory()->create(array_merge([
            'user_id' => $this->user->id,
            'trading_account_id' => $this->account->id,
        ], $attributes));
    }

    public function test_pages_require_login_and_render(): void
    {
        $this->get('/journal')->assertRedirect('/login');

        $this->actingAs($this->user);
        $this->get('/journal')->assertOk()->assertSee('Trade journal');
        $this->get('/journal/create')->assertOk();
        $this->get('/instruments')->assertOk()->assertSee('XAUUSD');

        $trade = $this->trade(['symbol' => 'EURUSD']);
        $this->get("/journal/{$trade->public_id}")->assertOk()->assertSee('EURUSD');
        $this->get("/journal/{$trade->public_id}/edit")->assertOk();
    }

    public function test_create_closed_gold_trade_calculates_every_value(): void
    {
        $this->actingAs($this->user);

        $this->fill(Livewire::test(Create::class), [
            'entry_reason' => 'Break and retest of 2648',
            'exit_reason' => 'Hit resistance',
            'emotion' => 'calm',
            'mistakes' => 'Moved stop too early',
            'lessons_learned' => 'Trust the plan',
            'personal_notes' => 'Felt good',
            'tags' => 'London, Breakout, london',
            'rating' => 4,
        ])->call('save')->assertHasNoErrors()->assertRedirect();

        $trade = Trade::sole();
        // (2662.50 − 2650.00) × 100 × 0.20 = 250.00; net = 250.00 − 1.40 = 248.60
        $this->assertSame('250.00', $trade->profit);
        $this->assertSame('248.60', $trade->net_profit);
        // risk = (2650 − 2645) × 100 × 0.20 = 100.00 → R = 248.60 / 100 = 2.486 → 2.49
        $this->assertSame('100.00', $trade->risk_amount);
        $this->assertSame('2.49', $trade->r_multiple);
        // pips = 12.50 / 0.1 (gold pip) = 125.0
        $this->assertEquals(125, (float) $trade->pips);
        $this->assertSame(AssetClass::Metal, $trade->asset_class);
        $this->assertSame(TradeSource::Manual, $trade->source);
        $this->assertSame(Instrument::whereNull('user_id')->where('symbol', 'XAUUSD')->value('id'), $trade->instrument_id);
        $this->assertStringStartsWith('M-', $trade->broker_ticket);
        $this->assertSame(['london', 'breakout'], $trade->tags);
        $this->assertSame('Trust the plan', $trade->lessons_learned);
        $this->assertSame('2026-11-20 09:15:00', $trade->opened_at->utc()->format('Y-m-d H:i:s'));
        $this->assertTrue(ActivityLog::where('event', 'trade.created')->exists());
    }

    public function test_times_are_entered_in_the_users_timezone_and_stored_in_utc(): void
    {
        $this->user->update(['timezone' => 'Asia/Dhaka']);
        $this->actingAs($this->user);

        $this->fill(Livewire::test(Create::class), ['opened_at' => '2026-11-20T15:00', 'closed_at' => '2026-11-20T16:30'])
            ->call('save')->assertHasNoErrors();

        $trade = Trade::sole();
        $this->assertSame('2026-11-20 09:00:00', $trade->opened_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-20 10:30:00', $trade->closed_at->utc()->format('Y-m-d H:i:s'));

        // Editing shows the local time again.
        $edit = Livewire::test(Edit::class, ['trade' => $trade]);
        $this->assertSame('2026-11-20T15:00', $edit->get('form.opened_at'));
    }

    public function test_open_trade_has_no_profit_and_does_not_need_exit_values(): void
    {
        $this->actingAs($this->user);

        $this->fill(Livewire::test(Create::class), ['status' => 'open', 'close_price' => '', 'closed_at' => ''])
            ->call('save')->assertHasNoErrors();

        $trade = Trade::sole();
        $this->assertSame(TradeStatus::Open, $trade->status);
        $this->assertNull($trade->close_price);
        $this->assertNull($trade->closed_at);
        $this->assertSame('0.00', $trade->net_profit);
        $this->assertNull($trade->r_multiple);
        $this->assertSame('100.00', $trade->risk_amount);
    }

    public function test_validation_rules(): void
    {
        $this->actingAs($this->user);

        $this->fill(Livewire::test(Create::class), ['close_price' => '', 'closed_at' => ''])
            ->call('save')->assertHasErrors(['form.close_price', 'form.closed_at']);

        $this->fill(Livewire::test(Create::class), ['volume' => '0', 'open_price' => '0'])
            ->call('save')->assertHasErrors(['form.volume', 'form.open_price']);

        $this->fill(Livewire::test(Create::class), ['volume' => '-1', 'open_price' => 'abc'])
            ->call('save')->assertHasErrors(['form.volume', 'form.open_price']);

        $this->fill(Livewire::test(Create::class), ['closed_at' => '2026-11-19T09:00'])
            ->call('save')->assertHasErrors(['form.closed_at']);

        $this->fill(Livewire::test(Create::class), ['emotion' => 'ecstatic', 'rating' => 9])
            ->call('save')->assertHasErrors(['form.emotion', 'form.rating']);

        $this->assertSame(0, Trade::count());
    }

    public function test_unknown_symbol_is_rejected(): void
    {
        $this->actingAs($this->user);

        $this->fill(Livewire::test(Create::class), ['symbol' => 'FOOBAR'])
            ->call('save')->assertHasErrors(['form.symbol']);

        $this->assertSame(0, Trade::count());
    }

    public function test_broker_suffixed_symbol_resolves_to_the_instrument(): void
    {
        $this->actingAs($this->user);

        $this->fill(Livewire::test(Create::class), ['symbol' => 'XAUUSDm'])->call('save')->assertHasNoErrors();

        $this->assertSame('XAUUSD', Trade::sole()->instrument->symbol);
        $this->assertSame('XAUUSDM', Trade::sole()->symbol);
    }

    public function test_cross_pair_needs_a_conversion_rate(): void
    {
        $this->actingAs($this->user);

        $base = ['symbol' => 'EURGBP', 'open_price' => '0.83000', 'close_price' => '0.83500', 'stop_loss' => '', 'take_profit' => '', 'volume' => '1'];

        $this->fill(Livewire::test(Create::class), $base)
            ->call('save')->assertHasErrors(['form.conversion_rate']);

        $this->fill(Livewire::test(Create::class), $base + ['conversion_rate' => '1.27'])
            ->call('save')->assertHasNoErrors();

        // (0.835 − 0.830) × 100000 × 1 × 1.27 = 635.00
        $this->assertSame('635.00', Trade::sole()->profit);
    }

    public function test_broker_reported_gross_profit_overrides_the_calculation(): void
    {
        $this->actingAs($this->user);

        $this->fill(Livewire::test(Create::class), ['gross_profit' => '249.80'])->call('save')->assertHasNoErrors();

        $this->assertSame('249.80', Trade::sole()->profit);
        $this->assertSame('248.40', Trade::sole()->net_profit);
    }

    public function test_live_preview_shows_calculated_values(): void
    {
        $this->actingAs($this->user);

        $component = $this->fill(Livewire::test(Create::class));
        $preview = $component->instance()->preview();

        $this->assertSame('250.00', $preview->grossProfit);
        $this->assertSame('248.60', $preview->netProfit);
        $this->assertSame('2.49', $preview->rMultiple);
    }

    public function test_new_strategy_is_created_for_the_user(): void
    {
        $this->actingAs($this->user);

        $this->fill(Livewire::test(Create::class), ['new_strategy' => 'London breakout'])->call('save')->assertHasNoErrors();

        $strategy = TradingStrategy::sole();
        $this->assertSame($this->user->id, $strategy->user_id);
        $this->assertSame($strategy->id, Trade::sole()->trading_strategy_id);

        // Reusing the name does not create a duplicate.
        $this->fill(Livewire::test(Create::class), ['new_strategy' => 'London breakout'])->call('save')->assertHasNoErrors();
        $this->assertSame(1, TradingStrategy::count());
    }

    public function test_duplicate_ticket_on_same_account_is_rejected(): void
    {
        $this->actingAs($this->user);
        $this->trade(['broker_ticket' => '555']);

        $this->fill(Livewire::test(Create::class), ['broker_ticket' => '555'])
            ->call('save')->assertHasErrors(['form.broker_ticket']);
    }

    public function test_edit_recalculates_and_keeps_the_ticket(): void
    {
        $this->actingAs($this->user);
        $this->fill(Livewire::test(Create::class))->call('save');
        $trade = Trade::sole();
        $ticket = $trade->broker_ticket;

        Livewire::test(Edit::class, ['trade' => $trade])
            ->set('form.close_price', '2640.00')
            ->call('save')->assertHasNoErrors()->assertRedirect();

        $trade->refresh();
        // (2640 − 2650) × 100 × 0.20 = −200.00; net = −201.40; R = −2.014 → −2.01
        $this->assertSame('-200.00', $trade->profit);
        $this->assertSame('-201.40', $trade->net_profit);
        $this->assertSame('-2.01', $trade->r_multiple);
        $this->assertSame($ticket, $trade->broker_ticket);
        $this->assertTrue(ActivityLog::where('event', 'trade.updated')->exists());
    }

    public function test_delete_soft_deletes_trade_and_screenshots(): void
    {
        Storage::fake('local');
        $this->actingAs($this->user);
        $this->fill(Livewire::test(Create::class))
            ->set('screenshots', [UploadedFile::fake()->image('chart.png')])
            ->call('save')->assertHasNoErrors();
        $trade = Trade::sole();

        Livewire::test(Show::class, ['trade' => $trade])->call('delete')->assertRedirect(route('journal.index'));

        $this->assertSoftDeleted($trade);
        $this->assertSame(0, TradeScreenshot::count());
    }

    public function test_screenshot_upload_is_private_and_served_only_to_the_owner(): void
    {
        Storage::fake('local');
        $this->actingAs($this->user);

        $this->fill(Livewire::test(Create::class))
            ->set('screenshots', [UploadedFile::fake()->image('entry.png', 800, 500)])
            ->call('save')->assertHasNoErrors();

        $shot = TradeScreenshot::sole();
        $this->assertSame('local', $shot->disk);
        $this->assertStringStartsWith("users/{$this->user->id}/screenshots/", $shot->path);
        Storage::disk('local')->assertExists($shot->path);

        $this->get(route('screenshots.show', $shot))->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Type', 'image/png');

        $other = User::factory()->create();
        $this->actingAs($other)->get(route('screenshots.show', $shot))->assertNotFound();
        auth()->logout();
        $this->get(route('screenshots.show', $shot))->assertRedirect('/login');
    }

    public function test_non_image_uploads_are_rejected(): void
    {
        Storage::fake('local');
        $this->actingAs($this->user);

        $this->fill(Livewire::test(Create::class))
            ->set('screenshots', [UploadedFile::fake()->create('evil.php', 10, 'text/x-php')])
            ->assertHasErrors(['screenshots.0']);
    }

    public function test_plan_screenshot_limit_is_enforced(): void
    {
        Storage::fake('local');
        $this->actingAs($this->user); // free plan: 2 per trade

        $this->fill(Livewire::test(Create::class))
            ->set('screenshots', [
                UploadedFile::fake()->image('a.png'),
                UploadedFile::fake()->image('b.png'),
                UploadedFile::fake()->image('c.png'),
            ])
            ->call('save')->assertHasErrors(['screenshots']);

        // The whole save is rolled back.
        $this->assertSame(0, Trade::count());
        $this->assertSame(0, TradeScreenshot::count());
    }

    public function test_other_users_trades_are_not_reachable(): void
    {
        $other = User::factory()->create();
        $foreign = Trade::factory()->create(['user_id' => $other->id, 'symbol' => 'GBPUSD']);

        $this->actingAs($this->user);
        $this->get("/journal/{$foreign->public_id}")->assertNotFound();
        $this->get("/journal/{$foreign->public_id}/edit")->assertNotFound();

        Livewire::test(Index::class)->assertDontSee($foreign->broker_ticket);
    }

    public function test_cannot_journal_onto_another_users_account_or_strategy(): void
    {
        $other = User::factory()->create();
        $foreignAccount = TradingAccount::factory()->create(['user_id' => $other->id]);
        $foreignStrategy = TradingStrategy::factory()->create(['user_id' => $other->id]);

        $this->actingAs($this->user);
        $this->fill(Livewire::test(Create::class), [
            'trading_account_id' => $foreignAccount->id,
            'trading_strategy_id' => $foreignStrategy->id,
        ])->call('save')->assertHasErrors(['form.trading_account_id', 'form.trading_strategy_id']);

        $this->assertSame(0, Trade::withoutGlobalScopes()->count());
    }

    public function test_filters_search_and_pagination(): void
    {
        $this->actingAs($this->user);
        $strategy = TradingStrategy::factory()->create(['user_id' => $this->user->id, 'name' => 'Trend']);
        $second = TradingAccount::factory()->create(['user_id' => $this->user->id, 'name' => 'XM Swing']);

        $win = $this->trade(['symbol' => 'XAUUSD', 'asset_class' => AssetClass::Metal, 'direction' => 'buy', 'profit' => '120.00', 'commission' => '0', 'swap' => '0', 'trading_strategy_id' => $strategy->id, 'opened_at' => '2026-11-10 10:00:00', 'closed_at' => '2026-11-10 12:00:00', 'mistakes' => 'chased the entry']);
        $loss = $this->trade(['symbol' => 'EURUSD', 'asset_class' => AssetClass::Forex, 'direction' => 'sell', 'profit' => '-50.00', 'commission' => '0', 'swap' => '0', 'opened_at' => '2026-11-15 10:00:00', 'closed_at' => '2026-11-15 12:00:00']);
        $open = $this->trade(['trading_account_id' => $second->id, 'symbol' => 'BTCUSD', 'asset_class' => AssetClass::Crypto, 'direction' => 'buy', 'status' => 'open', 'close_price' => null, 'closed_at' => null, 'profit' => '0', 'commission' => '0', 'swap' => '0', 'opened_at' => '2026-11-20 10:00:00']);

        $ids = fn ($component) => $component->instance()->query()->pluck('id')->all();

        $c = Livewire::test(Index::class);
        $this->assertSame([$open->id, $loss->id, $win->id], $ids($c));
        $this->assertSame([$win->id], $ids($c->set('search', 'chased')));
        $this->assertSame([$loss->id], $ids($c->set('search', '')->set('result', 'loss')));
        $this->assertSame([$win->id], $ids($c->set('result', 'win')));
        $this->assertSame([$open->id], $ids($c->set('result', '')->set('status', 'open')));
        $this->assertSame([$open->id], $ids($c->set('status', '')->set('account', $second->public_id)));
        $this->assertSame([$loss->id], $ids($c->set('account', '')->set('assetClass', 'forex')));
        $this->assertSame([$loss->id], $ids($c->set('assetClass', '')->set('direction', 'sell')));
        $this->assertSame([$win->id], $ids($c->set('direction', '')->set('strategy', $strategy->public_id)));
        $this->assertSame([$loss->id], $ids($c->set('strategy', '')->set('from', '2026-11-12')->set('to', '2026-11-16')));
        $this->assertSame([$win->id, $loss->id, $open->id], $ids($c->call('clearFilters')->call('sortBy', 'opened_at')));

        // Sorting only accepts whitelisted columns.
        $c->call('sortBy', 'user_id');
        $this->assertSame('opened_at', $c->get('sort'));

        // Wildcards in search are literal.
        $this->assertSame([], $ids($c->set('search', '%')));

        // Pagination: 15 per page.
        Trade::factory()->count(20)->create(['user_id' => $this->user->id, 'trading_account_id' => $this->account->id]);
        $page = Livewire::test(Index::class)->viewData('trades');
        $this->assertSame(15, $page->count());
        $this->assertSame(23, $page->total());
    }

    public function test_user_instrument_override_is_private_and_used_for_calculation(): void
    {
        $this->actingAs($this->user);

        // This user's broker quotes US30 at 10 per contract instead of 1.
        Livewire::test(InstrumentsIndex::class)
            ->call('edit', Instrument::whereNull('user_id')->where('symbol', 'US30')->value('id'))
            ->set('contract_size', '10')
            ->call('save')->assertHasNoErrors();

        $override = Instrument::where('user_id', $this->user->id)->sole();
        $this->assertSame('US30', $override->symbol);
        $this->assertSame('1.0000', Instrument::whereNull('user_id')->where('symbol', 'US30')->value('contract_size'));

        $this->fill(Livewire::test(Create::class), ['symbol' => 'US30', 'open_price' => '44000', 'close_price' => '44050', 'stop_loss' => '', 'take_profit' => '', 'volume' => '1', 'commission' => '0'])
            ->call('save')->assertHasNoErrors();
        // 50 × 10 × 1 = 500.00
        $this->assertSame('500.00', Trade::sole()->profit);

        // Another user still gets the default and cannot touch the override.
        $other = User::factory()->create();
        $this->actingAs($other);
        $this->assertSame('1.0000', Instrument::resolveFor($other, 'US30')->contract_size);
        $this->assertThrows(fn () => Livewire::test(InstrumentsIndex::class)->call('edit', $override->id), ModelNotFoundException::class);
        $this->assertThrows(fn () => Livewire::test(InstrumentsIndex::class)->call('resetToDefault', $override->id), ModelNotFoundException::class);
        $this->assertModelExists($override);
    }

    public function test_non_admin_cannot_change_global_instruments(): void
    {
        $this->actingAs($this->user);
        $global = Instrument::whereNull('user_id')->where('symbol', 'XAUUSD')->firstOrFail();

        Livewire::test(InstrumentsIndex::class)
            ->set('editing', true)
            ->set('editingId', $global->id)
            ->set('symbol', 'XAUUSD')->set('name', 'Gold')->set('asset_class', 'metal')
            ->set('base_currency', 'XAU')->set('quote_currency', 'USD')
            ->set('contract_size', '1')->set('pip_size', '0.01')->set('price_digits', '2')
            ->call('save')->assertForbidden();

        $this->assertSame('100.0000', $global->fresh()->contract_size);
    }
}
