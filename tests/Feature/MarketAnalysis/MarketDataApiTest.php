<?php

namespace Tests\Feature\MarketAnalysis;

use App\Enums\ConnectionStatus;
use App\Models\Broker;
use App\Models\MarketCandle;
use App\Models\TradingAccount;
use App\Models\User;
use Database\Seeders\BrokerSeeder;
use Database\Seeders\InstrumentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MarketDataApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private TradingAccount $account;

    private string $token;

    /** 2026-11-20 10:00:00 UTC */
    private const T0 = 1795168800;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([BrokerSeeder::class, InstrumentSeeder::class]);
        $this->user = User::factory()->create();
        [$this->account, $this->token] = $this->connected($this->user);
    }

    /**
     * @return array{0: TradingAccount, 1: string}
     */
    private function connected(User $user): array
    {
        $account = TradingAccount::factory()->create([
            'user_id' => $user->id, 'broker_id' => Broker::where('slug', 'exness')->value('id'),
            'platform' => 'mt5', 'connector' => 'mt5', 'account_number' => (string) random_int(10000000, 99999999),
            'server' => 'Exness-MT5Real8', 'currency' => 'USD',
        ]);
        $token = $account->issueSyncToken();
        $account->forceFill(['connection_status' => ConnectionStatus::Connected])->save();

        return [$account, $token];
    }

    private function bar(int $time, string $close = '2652.70', string $high = '2655.00', string $low = '2648.30'): array
    {
        return ['time' => $time, 'open' => '2650.10', 'high' => $high, 'low' => $low, 'close' => $close, 'tick_volume' => 1500];
    }

    private function push(array $series, int $offset = 7200, ?string $token = null)
    {
        return $this->withToken($token ?? $this->token)->postJson('/api/v1/market/candles', [
            'bridge' => ['type' => 'python', 'version' => '1.1.0'],
            'utc_offset_seconds' => $offset,
            'series' => $series,
        ]);
    }

    public function test_bridge_pushes_candles_converted_to_utc(): void
    {
        // Server time is UTC+2: bar stamped 12:00 server time opened at 10:00 UTC.
        $this->push([['symbol' => 'xauusdm', 'timeframe' => 'H1', 'candles' => [$this->bar(self::T0 + 7200), $this->bar(self::T0 + 10800)]]])
            ->assertOk()
            ->assertJsonPath('series.0.symbol', 'XAUUSDM')
            ->assertJsonPath('series.0.received', 2)
            ->assertJsonPath('series.0.stored', 2)
            ->assertJsonPath('series.0.skipped', 0);

        $first = MarketCandle::query()->ownedBy($this->user)->orderBy('opened_at')->first();
        $this->assertSame('2026-11-20 10:00:00', $first->opened_at->format('Y-m-d H:i:s'));
        $this->assertSame('2652.70000000', $first->close);
        $this->assertSame($this->account->id, $first->trading_account_id);
        $this->assertSame('mt5_bridge', $first->source);
    }

    public function test_resending_bars_updates_instead_of_duplicating(): void
    {
        $this->push([['symbol' => 'XAUUSD', 'timeframe' => 'H1', 'candles' => [$this->bar(self::T0)]]], 0)->assertOk();
        $this->push([['symbol' => 'XAUUSD', 'timeframe' => 'H1', 'candles' => [$this->bar(self::T0, '2654.00'), $this->bar(self::T0 + 3600)]]], 0)->assertOk();

        $this->assertSame(2, MarketCandle::query()->ownedBy($this->user)->count());
        $this->assertSame('2654.00000000', MarketCandle::query()->ownedBy($this->user)->orderBy('opened_at')->value('close'));
    }

    public function test_invalid_bars_are_skipped_and_counted(): void
    {
        $this->push([['symbol' => 'XAUUSD', 'timeframe' => 'H1', 'candles' => [
            $this->bar(self::T0),
            $this->bar(self::T0 + 3600, '2660.00'),          // close above high
            ['time' => self::T0 + 7200, 'open' => 'abc', 'high' => '1', 'low' => '1', 'close' => '1'],
            'not a bar',
        ]]], 0)->assertOk()->assertJsonPath('series.0.stored', 1)->assertJsonPath('series.0.skipped', 3);
    }

    public function test_envelope_is_validated(): void
    {
        $this->push([['symbol' => 'XAUUSD', 'timeframe' => 'H2', 'candles' => [$this->bar(self::T0)]]])->assertStatus(422)->assertJsonValidationErrors('series.0.timeframe');
        $this->push([['symbol' => 'BAD SYMBOL!', 'timeframe' => 'H1', 'candles' => [$this->bar(self::T0)]]])->assertStatus(422);
        $this->push([['symbol' => 'XAUUSD', 'timeframe' => 'H1', 'candles' => []]])->assertStatus(422);
        $this->push([], 0)->assertStatus(422);
    }

    public function test_token_is_required_and_data_stays_with_its_owner(): void
    {
        $this->postJson('/api/v1/market/candles', [])->assertStatus(401);
        $this->push([['symbol' => 'XAUUSD', 'timeframe' => 'H1', 'candles' => [$this->bar(self::T0)]]], 0, 'tp_wrong')->assertStatus(401);

        $other = User::factory()->create();
        [, $otherToken] = $this->connected($other);
        $this->push([['symbol' => 'XAUUSD', 'timeframe' => 'H1', 'candles' => [$this->bar(self::T0)]]], 0, $otherToken)->assertOk();

        $this->assertSame(1, MarketCandle::query()->ownedBy($other)->count());
        $this->assertSame(0, MarketCandle::query()->ownedBy($this->user)->count());
    }

    public function test_old_bars_beyond_the_keep_limit_are_pruned(): void
    {
        config(['tradepilot.analysis.keep_candles' => 3]);
        $bars = array_map(fn ($i) => $this->bar(self::T0 + $i * 3600), range(0, 4));
        $this->push([['symbol' => 'XAUUSD', 'timeframe' => 'H1', 'candles' => $bars]], 0)->assertOk();

        $kept = MarketCandle::query()->ownedBy($this->user)->orderBy('opened_at')->pluck('opened_at')->map->getTimestamp()->all();
        $this->assertSame([self::T0 + 7200, self::T0 + 10800, self::T0 + 14400], $kept);
    }

    public function test_status_tells_the_bridge_which_candles_to_send(): void
    {
        $this->withToken($this->token)->getJson('/api/v1/sync/status')
            ->assertOk()->assertJsonPath('market_data.symbols', [])->assertJsonPath('market_data.endpoint', '/api/v1/market/candles');

        $this->account->forceFill(['market_watchlist' => ['symbols' => ['XAUUSDM'], 'timeframes' => ['H1', 'D1']]])->save();

        $this->withToken($this->token)->getJson('/api/v1/sync/status')
            ->assertJsonPath('market_data.symbols', ['XAUUSDM'])
            ->assertJsonPath('market_data.timeframes', ['H1', 'D1'])
            ->assertJsonPath('market_data.candles', 300)
            ->assertJsonPath('market_data.interval_seconds', 300);
    }

    public function test_bridges_contain_no_trading_calls(): void
    {
        $ea = file_get_contents(base_path('bridge/mql5/TradePilotExporter.mq5'));
        foreach (['OrderSend', 'CTrade', 'PositionClose', 'OrderModify', 'PositionModify'] as $call) {
            $this->assertStringNotContainsString($call, $ea);
        }
        $this->assertStringContainsString('CopyRates(sym, period, 1, count, rates)', $ea); // closed bars only
    }
}
