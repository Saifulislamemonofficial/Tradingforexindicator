<?php

namespace Tests\Feature\Psychology;

use App\Enums\TradeSource;
use App\Livewire\Pages\Journal\Create;
use App\Livewire\Pages\Journal\Edit;
use App\Livewire\Pages\Journal\Review;
use App\Models\Subscription;
use App\Models\Trade;
use App\Models\TradingAccount;
use App\Models\TradingStrategy;
use App\Models\User;
use Database\Seeders\BrokerSeeder;
use Database\Seeders\InstrumentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Psychology journal entry: on the full trade form and on the journal-only
 * review page that also works for synced trades.
 */
class TradeReviewTest extends TestCase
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
        $this->account = TradingAccount::factory()->create(['user_id' => $this->user->id, 'currency' => 'USD']);
        $this->actingAs($this->user);
    }

    private function mt5Trade(): Trade
    {
        return Trade::factory()->create([
            'user_id' => $this->user->id,
            'trading_account_id' => $this->account->id,
            'source' => TradeSource::Mt5,
            'status' => 'closed',
            'symbol' => 'XAUUSD',
            'open_price' => '2650.12000000',
            'close_price' => '2661.30000000',
            'volume' => '0.2000',
            'profit' => '223.60',
            'commission' => '-1.40',
            'swap' => '-0.35',
            'risk_amount' => '100.00',
            'emotion' => null,
            'rating' => null,
        ]);
    }

    public function test_review_saves_psychology_without_touching_broker_data(): void
    {
        $trade = $this->mt5Trade();
        $fields = ['open_price', 'close_price', 'volume', 'profit', 'commission', 'swap', 'net_profit', 'r_multiple', 'opened_at', 'closed_at'];
        $before = $trade->fresh()->only($fields);
        $strategy = TradingStrategy::factory()->create(['user_id' => $this->user->id, 'name' => 'Gold Pullback']);

        Livewire::test(Review::class, ['trade' => $trade])
            ->set('form.trading_strategy_id', $strategy->id)
            ->set('form.emotion', 'calm')
            ->set('form.emotion_after', 'confident')
            ->set('form.confidence', 8)
            ->set('form.followed_plan', '0')
            ->set('form.mistake_tags', ['oversized', 'fomo'])
            ->set('form.rating', 4)
            ->set('form.tags', 'Trend, news')
            ->set('form.entry_reason', 'H1 EMA pullback.')
            ->set('form.exit_reason', 'TP hit.')
            ->set('form.mistakes', 'Entered before the candle closed.')
            ->set('form.lessons_learned', 'Wait for the close.')
            ->set('form.personal_notes', 'Felt rushed.')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('journal.show', $trade));

        $trade->refresh();
        $this->assertEquals($before, $trade->only($fields));
        $this->assertSame('221.85', $trade->net_profit); // 223.60 - 1.40 - 0.35
        $this->assertSame($strategy->id, $trade->trading_strategy_id);
        $this->assertSame(['calm', 'confident', 8, false], [$trade->emotion, $trade->emotion_after, $trade->confidence, $trade->followed_plan]);
        $this->assertSame(['fomo', 'oversized'], $trade->mistake_tags); // catalogue order
        $this->assertSame(['trend', 'news'], $trade->tags);
        $this->assertSame('Wait for the close.', $trade->lessons_learned);
        $this->assertTrue($trade->hasPsychology());

        $this->get(route('journal.show', $trade))->assertOk()
            ->assertSee('Emotion after exit')->assertSee('8 / 10')->assertSee('FOMO entry')->assertSee('Position too large');
    }

    public function test_review_clears_fields_and_validates_values(): void
    {
        $trade = $this->mt5Trade();
        $trade->forceFill(['emotion' => 'calm', 'confidence' => 5, 'followed_plan' => true, 'mistake_tags' => ['fomo']])->save();

        Livewire::test(Review::class, ['trade' => $trade])
            ->assertSet('form.followed_plan', '1')
            ->assertSet('form.mistake_tags', ['fomo'])
            ->set('form.emotion', '')
            ->set('form.confidence', null)
            ->set('form.followed_plan', '')
            ->set('form.mistake_tags', [])
            ->call('save')
            ->assertHasNoErrors();

        $trade->refresh();
        $this->assertNull($trade->emotion);
        $this->assertNull($trade->confidence);
        $this->assertNull($trade->followed_plan);
        $this->assertNull($trade->mistake_tags);
        $this->assertFalse($trade->hasPsychology());

        Livewire::test(Review::class, ['trade' => $trade])
            ->set('form.confidence', 11)
            ->set('form.emotion', 'sleepy')
            ->set('form.followed_plan', 'maybe')
            ->set('form.mistake_tags', ['fomo', 'not_a_mistake'])
            ->call('save')
            ->assertHasErrors(['form.confidence', 'form.emotion', 'form.followed_plan', 'form.mistake_tags.1']);
    }

    public function test_review_rejects_another_users_strategy_and_trade(): void
    {
        $trade = $this->mt5Trade();
        $foreign = TradingStrategy::factory()->create();

        Livewire::test(Review::class, ['trade' => $trade])
            ->set('form.trading_strategy_id', $foreign->id)
            ->call('save')
            ->assertHasErrors(['form.trading_strategy_id']);

        $otherTrade = Trade::factory()->create();
        $this->get(route('journal.review', $otherTrade))->assertNotFound();
    }

    public function test_synced_trades_redirect_from_full_edit_to_review(): void
    {
        $trade = $this->mt5Trade();

        Livewire::test(Edit::class, ['trade' => $trade])->assertRedirect(route('journal.review', $trade));
        $this->get(route('journal.show', $trade))->assertOk()
            ->assertSee('Review &amp; psychology', false)
            ->assertDontSee(route('journal.edit', $trade));
    }

    public function test_full_trade_form_stores_psychology_fields(): void
    {
        Livewire::test(Create::class)
            ->set('form.trading_account_id', $this->account->id)
            ->set('form.symbol', 'EURUSD')
            ->set('form.direction', 'buy')
            ->set('form.status', 'closed')
            ->set('form.opened_at', '2026-11-20T09:00')
            ->set('form.closed_at', '2026-11-20T10:00')
            ->set('form.open_price', '1.10000')
            ->set('form.close_price', '1.10100')
            ->set('form.volume', '0.10')
            ->set('form.emotion', 'anxious')
            ->set('form.emotion_after', 'calm')
            ->set('form.confidence', 3)
            ->set('form.followed_plan', '1')
            ->set('form.mistake_tags', ['early_exit'])
            ->call('save')
            ->assertHasNoErrors();

        $trade = Trade::query()->latest('id')->firstOrFail();
        $this->assertSame(['anxious', 'calm', 3, true, ['early_exit']], [$trade->emotion, $trade->emotion_after, $trade->confidence, $trade->followed_plan, $trade->mistake_tags]);
        $this->assertSame('10.00', $trade->net_profit);

        Livewire::test(Edit::class, ['trade' => $trade])
            ->assertSet('form.confidence', 3)
            ->assertSet('form.followed_plan', '1')
            ->assertSet('form.mistake_tags', ['early_exit']);
    }

    public function test_resync_keeps_psychology(): void
    {
        $trade = $this->mt5Trade();
        $trade->forceFill(['emotion_after' => 'calm', 'confidence' => 7, 'followed_plan' => true, 'mistake_tags' => ['fomo']])->save();

        // A broker update (as PositionBuilder does) only fills execution fields.
        $trade->fill(['profit' => '230.00', 'close_price' => '2661.60000000'])->save();

        $trade->refresh();
        $this->assertSame(['calm', 7, true, ['fomo']], [$trade->emotion_after, $trade->confidence, $trade->followed_plan, $trade->mistake_tags]);
    }
}
