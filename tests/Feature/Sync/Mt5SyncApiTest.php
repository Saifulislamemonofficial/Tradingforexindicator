<?php

namespace Tests\Feature\Sync;

use App\Enums\ConnectionStatus;
use App\Enums\TradeSource;
use App\Enums\TradeStatus;
use App\Models\Broker;
use App\Models\BrokerRawDeal;
use App\Models\BrokerSyncRun;
use App\Models\Trade;
use App\Models\TradingAccount;
use App\Models\User;
use App\Services\TradingAccountService;
use Database\Seeders\BrokerSeeder;
use Database\Seeders\InstrumentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Mt5SyncApiTest extends TestCase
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
        [$this->account, $this->token] = $this->connectedAccount($this->user, '81234567', 'Exness-MT5Real8');
    }

    /**
     * @return array{0: TradingAccount, 1: string}
     */
    private function connectedAccount(User $user, string $login, string $server, string $broker = 'exness'): array
    {
        $account = TradingAccount::factory()->create([
            'user_id' => $user->id,
            'broker_id' => Broker::where('slug', $broker)->value('id'),
            'platform' => 'mt5',
            'connector' => 'mt5',
            'account_number' => $login,
            'server' => $server,
            'currency' => 'USD',
        ]);
        $token = $account->issueSyncToken();
        $account->forceFill(['connection_status' => ConnectionStatus::Pending])->save();

        return [$account, $token];
    }

    private function snapshot(array $overrides = []): array
    {
        return array_merge([
            'login' => '81234567',
            'server' => 'Exness-MT5Real8',
            'currency' => 'USD',
            'balance' => '10250.75',
            'equity' => '10301.20',
            'leverage' => 500,
            'utc_offset_seconds' => 0,
        ], $overrides);
    }

    private function deal(string $ticket, string $position, string $type, string $entry, string $volume, string $price, string $profit = '0', int $minutes = 0, array $extra = []): array
    {
        return array_merge([
            'ticket' => $ticket,
            'order' => $ticket,
            'position_id' => $position,
            'symbol' => 'XAUUSDm',
            'type' => $type,
            'entry' => $entry,
            'volume' => $volume,
            'price' => $price,
            'profit' => $profit,
            'commission' => '0',
            'swap' => '0',
            'fee' => '0',
            'time' => self::T0 + $minutes * 60,
        ], $extra);
    }

    private function push(array $body, ?string $token = null)
    {
        return $this->withToken($token ?? $this->token)
            ->postJson('/api/v1/sync', $body + ['account' => $this->snapshot(), 'bridge' => ['type' => 'python', 'version' => '1.0.0']]);
    }

    public function test_requests_without_a_valid_token_are_rejected(): void
    {
        $this->postJson('/api/v1/sync', ['account' => $this->snapshot()])->assertUnauthorized();
        $this->withToken('tp_wrong')->getJson('/api/v1/sync/status')->assertUnauthorized();
        $this->withToken('not-a-token')->getJson('/api/v1/sync/status')->assertUnauthorized();
        $this->assertSame(0, BrokerSyncRun::withoutGlobalScopes()->count());
    }

    public function test_https_is_required_when_enabled(): void
    {
        config(['tradepilot.mt5_bridge.require_https' => true]);

        $this->withToken($this->token)->getJson('/api/v1/sync/status')->assertForbidden();
        $this->withToken($this->token)->getJson('https://localhost/api/v1/sync/status')->assertOk();
    }

    public function test_first_push_connects_and_updates_balance(): void
    {
        $this->push([])->assertOk()->assertJson(['status' => 'success']);

        $this->account->refresh();
        $this->assertSame(ConnectionStatus::Connected, $this->account->connection_status);
        $this->assertSame('10250.75', $this->account->current_balance);
        $this->assertSame('10301.20', $this->account->current_equity);
        $this->assertSame(500, $this->account->leverage);
        $this->assertSame('python', $this->account->bridge_type);
        $this->assertNotNull($this->account->last_synced_at);
        $this->assertNotNull($this->account->connected_at);
    }

    public function test_simple_closed_trade_is_normalised_from_deals(): void
    {
        $this->push(['deals' => [
            $this->deal('1001', '5001', 'buy', 'in', '0.20', '2650.00', '0', 0, ['commission' => '-1.40', 'sl' => '2645', 'tp' => '2665']),
            $this->deal('1002', '5001', 'sell', 'out', '0.20', '2662.50', '250.00', 145, ['swap' => '-0.35']),
            ['ticket' => '1003', 'type' => 'balance', 'entry' => 'none', 'volume' => '0', 'price' => '0', 'profit' => '5000', 'time' => self::T0 - 86400],
        ]])->assertOk()->assertJson(['received' => 3, 'created' => 1, 'skipped' => 0]);

        $trade = Trade::withoutGlobalScopes()->sole();
        $this->assertSame($this->user->id, $trade->user_id);
        $this->assertSame('5001', $trade->broker_ticket);
        $this->assertSame('5001', $trade->position_id);
        $this->assertSame(TradeSource::Mt5, $trade->source);
        $this->assertSame(TradeStatus::Closed, $trade->status);
        $this->assertSame('XAUUSD', $trade->symbol); // broker suffix mapped to the instrument
        $this->assertSame('buy', $trade->direction->value);
        $this->assertSame('2650.00000000', $trade->open_price);
        $this->assertSame('2662.50000000', $trade->close_price);
        $this->assertSame('250.00', $trade->profit);
        $this->assertSame('-1.40', $trade->commission);
        $this->assertSame('-0.35', $trade->swap);
        $this->assertSame('248.25', $trade->net_profit);
        // risk = 5 × 100 × 0.20 = 100 → R = 2.4825 → 2.48
        $this->assertSame('100.00', $trade->risk_amount);
        $this->assertSame('2.48', $trade->r_multiple);
        $this->assertSame('2026-11-20 10:00:00', $trade->opened_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-20 12:25:00', $trade->closed_at->utc()->format('Y-m-d H:i:s'));

        // The balance deal is kept as raw data but is not a trade.
        $this->assertSame(3, BrokerRawDeal::withoutGlobalScopes()->count());
        $this->assertSame('XAUUSDM', BrokerRawDeal::withoutGlobalScopes()->where('deal_ticket', '1001')->value('symbol'));
    }

    public function test_duplicate_sync_does_not_create_duplicates(): void
    {
        $deals = [
            $this->deal('1001', '5001', 'buy', 'in', '0.10', '2650.00'),
            $this->deal('1002', '5001', 'sell', 'out', '0.10', '2660.00', '100.00', 30),
        ];

        $this->push(['deals' => $deals])->assertJson(['created' => 1, 'skipped' => 0]);
        $this->push(['deals' => $deals])->assertJson(['created' => 0, 'updated' => 0, 'skipped' => 2]);
        $this->push(['deals' => array_reverse($deals)])->assertJson(['skipped' => 2]);

        $this->assertSame(1, Trade::withoutGlobalScopes()->count());
        $this->assertSame(2, BrokerRawDeal::withoutGlobalScopes()->count());
        $this->assertSame('100.00', Trade::withoutGlobalScopes()->sole()->profit);
    }

    public function test_partial_closes_and_multiple_deals_per_position(): void
    {
        // Scale in: 0.10 @ 2650 and 0.30 @ 2654 → avg (265 + 796.2) / 0.40 = 2653.00
        $this->push(['deals' => [
            $this->deal('2001', '7001', 'buy', 'in', '0.10', '2650.00', '0', 0, ['commission' => '-0.70']),
            $this->deal('2002', '7001', 'buy', 'in', '0.30', '2654.00', '0', 5, ['commission' => '-2.10']),
            // Partial close 0.20 @ 2660: (2660 − 2653) × 100 × 0.20 = 140.00
            $this->deal('2003', '7001', 'sell', 'out', '0.20', '2660.00', '140.00', 60),
        ]])->assertOk();

        $trade = Trade::withoutGlobalScopes()->sole();
        $this->assertSame(TradeStatus::Open, $trade->status);
        $this->assertSame('0.4000', $trade->volume);
        $this->assertSame('0.2000', $trade->closed_volume);
        $this->assertSame('2653.00000000', $trade->open_price);
        $this->assertNull($trade->close_price);
        $this->assertSame('140.00', $trade->profit); // realised so far
        $this->assertSame('-2.80', $trade->commission);

        // Final close 0.20 @ 2670: (2670 − 2653) × 100 × 0.20 = 340.00
        $this->push(['deals' => [
            $this->deal('2004', '7001', 'sell', 'out', '0.20', '2670.00', '340.00', 120, ['swap' => '-1.20']),
        ]])->assertJson(['updated' => 1]);

        $trade->refresh();
        $this->assertSame(TradeStatus::Closed, $trade->status);
        $this->assertSame('0.4000', $trade->closed_volume);
        $this->assertSame('2665.00000000', $trade->close_price); // (532 + 534) / 0.40
        $this->assertSame('480.00', $trade->profit);
        $this->assertSame('476.00', $trade->net_profit); // 480 − 2.80 − 1.20
        $this->assertSame('2026-11-20 12:00:00', $trade->closed_at->utc()->format('Y-m-d H:i:s'));
    }

    public function test_journal_notes_survive_resync(): void
    {
        $this->push(['deals' => [$this->deal('1001', '5001', 'buy', 'in', '0.10', '2650.00')]]);
        $trade = Trade::withoutGlobalScopes()->sole();
        $trade->forceFill(['entry_reason' => 'Retest', 'emotion' => 'calm', 'rating' => 5])->save();

        $this->push(['deals' => [$this->deal('1002', '5001', 'sell', 'out', '0.10', '2640.00', '-100.00', 30)]]);

        $trade->refresh();
        $this->assertSame(TradeStatus::Closed, $trade->status);
        $this->assertSame('Retest', $trade->entry_reason);
        $this->assertSame('calm', $trade->emotion);
        $this->assertSame(5, $trade->rating);
    }

    public function test_missing_opening_deal_is_reported_and_resolved_later(): void
    {
        $this->push(['deals' => [
            $this->deal('3002', '8001', 'sell', 'out', '0.10', '2660.00', '100.00', 60),
        ]])->assertOk()->assertJson(['status' => 'partial', 'created' => 0]);

        $this->assertSame(0, Trade::withoutGlobalScopes()->count());
        $run = BrokerSyncRun::withoutGlobalScopes()->latest('id')->first();
        $this->assertStringContainsString('opening deal is missing', $run->warnings[0]);

        // A later sync with a longer history range brings the opening deal.
        $this->push(['deals' => [
            $this->deal('3001', '8001', 'buy', 'in', '0.10', '2650.00'),
            $this->deal('3002', '8001', 'sell', 'out', '0.10', '2660.00', '100.00', 60),
        ]])->assertJson(['created' => 1, 'skipped' => 1, 'status' => 'success']);

        $this->assertSame(TradeStatus::Closed, Trade::withoutGlobalScopes()->sole()->status);
    }

    public function test_open_position_snapshot_fills_a_missing_entry(): void
    {
        // Position opened before the synced history window: only the snapshot knows it.
        $this->push(['positions' => [[
            'ticket' => '9001', 'symbol' => 'EURUSD', 'type' => 'sell', 'volume' => '1.00',
            'price_open' => '1.09500', 'sl' => '1.10000', 'tp' => '0', 'time' => self::T0,
        ]]])->assertJson(['created' => 1]);

        $trade = Trade::withoutGlobalScopes()->sole();
        $this->assertSame(TradeStatus::Open, $trade->status);
        $this->assertSame('1.10000000', $trade->stop_loss);
        $this->assertNull($trade->take_profit);
        $this->assertSame('500.00', $trade->risk_amount); // 0.005 × 100000 × 1

        // Its closing deal arrives later; the stored entry is used.
        $this->push(['deals' => [
            $this->deal('9102', '9001', 'buy', 'out', '1.00', '1.09000', '500.00', 90, ['symbol' => 'EURUSD']),
        ]])->assertJson(['updated' => 1, 'status' => 'success']);

        $trade->refresh();
        $this->assertSame(TradeStatus::Closed, $trade->status);
        $this->assertSame('1.09500000', $trade->open_price);
        $this->assertSame('500.00', $trade->net_profit);
        $this->assertSame('1.00', $trade->r_multiple);
    }

    public function test_more_volume_closed_than_opened_is_flagged(): void
    {
        $this->push(['deals' => [
            $this->deal('4001', '6001', 'buy', 'in', '0.10', '2650.00'),
            $this->deal('4002', '6001', 'sell', 'out', '0.30', '2660.00', '300.00', 10),
        ]])->assertJson(['status' => 'partial', 'created' => 0]);

        $this->assertSame(0, Trade::withoutGlobalScopes()->count());
    }

    public function test_unknown_symbol_is_imported_with_a_warning(): void
    {
        $this->push(['deals' => [
            $this->deal('4101', '6101', 'buy', 'in', '1', '100', '0', 0, ['symbol' => 'XYZABC']),
            $this->deal('4102', '6101', 'sell', 'out', '1', '110', '10.00', 5, ['symbol' => 'XYZABC']),
        ]])->assertJson(['created' => 1, 'status' => 'partial']);

        $trade = Trade::withoutGlobalScopes()->sole();
        $this->assertSame('XYZABC', $trade->symbol);
        $this->assertNull($trade->instrument_id);
        $this->assertSame('10.00', $trade->net_profit);
    }

    public function test_cross_pair_risk_uses_the_brokers_implied_rate(): void
    {
        // EURGBP on a USD account: broker profit 635.00 for 0.005 × 100000 → rate 1.27
        $this->push(['deals' => [
            $this->deal('4201', '6201', 'buy', 'in', '1', '0.83000', '0', 0, ['symbol' => 'EURGBP', 'sl' => '0.82500']),
            $this->deal('4202', '6201', 'sell', 'out', '1', '0.83500', '635.00', 30, ['symbol' => 'EURGBP']),
        ]])->assertOk();

        $trade = Trade::withoutGlobalScopes()->sole();
        $this->assertSame('635.00', $trade->risk_amount); // 0.005 × 100000 × 1.27
        $this->assertSame('1.00', $trade->r_multiple);
    }

    public function test_server_time_offset_is_converted_to_utc(): void
    {
        // XM-style server at UTC+2: server time 12:00 is 10:00 UTC.
        $this->push([
            'deals' => [$this->deal('5101', '7101', 'buy', 'in', '0.10', '2650.00', '0', 0, ['time' => self::T0 + 7200])],
            'account' => $this->snapshot(['utc_offset_seconds' => 7200]),
        ]);

        $this->assertSame('2026-11-20 10:00:00', Trade::withoutGlobalScopes()->sole()->opened_at->utc()->format('Y-m-d H:i:s'));
    }

    public function test_terminal_logged_in_to_another_account_is_rejected(): void
    {
        $this->push(['account' => $this->snapshot(['login' => '99999999']), 'deals' => [
            $this->deal('1001', '5001', 'buy', 'in', '0.10', '2650.00'),
        ]])->assertUnprocessable();

        $this->assertSame(0, BrokerRawDeal::withoutGlobalScopes()->count());
        $this->account->refresh();
        $this->assertSame(ConnectionStatus::Error, $this->account->connection_status);
        $this->assertStringContainsString('99999999', $this->account->last_sync_error);

        $this->push(['account' => $this->snapshot(['server' => 'Exness-MT5Trial']), 'deals' => []])->assertUnprocessable();
    }

    public function test_invalid_payload_is_rejected_without_saving(): void
    {
        $this->push(['deals' => [
            $this->deal('1001', '5001', 'buy', 'in', '0.10', '2650.00'),
            $this->deal('1002', '', 'sell', 'out', 'abc', '2660.00'),
        ]])->assertUnprocessable()->assertJsonValidationErrors(['deals.1.volume', 'deals.1.position_id']);

        $this->assertSame(0, BrokerRawDeal::withoutGlobalScopes()->count());
    }

    public function test_bridge_errors_are_logged_and_shown(): void
    {
        $this->withToken($this->token)->postJson('/api/v1/sync/error', ['message' => 'Terminal not logged in <script>'])
            ->assertOk();

        $this->account->refresh();
        $this->assertSame(ConnectionStatus::Error, $this->account->connection_status);
        $run = BrokerSyncRun::withoutGlobalScopes()->sole();
        $this->assertSame('failed', $run->status);
        $this->assertSame('Bridge error: Terminal not logged in ', $run->message);

        // The next successful push recovers the connection.
        $this->push([])->assertOk();
        $this->assertSame(ConnectionStatus::Connected, $this->account->fresh()->connection_status);
        $this->assertNull($this->account->fresh()->last_sync_error);
    }

    public function test_disconnect_revokes_the_token(): void
    {
        $this->push([])->assertOk();
        app(TradingAccountService::class)->disconnect($this->account);

        $this->push([])->assertUnauthorized();
    }

    public function test_csv_and_inactive_accounts_cannot_use_the_bridge(): void
    {
        $this->account->forceFill(['is_active' => false])->save();
        $this->push([])->assertUnauthorized();
    }

    public function test_status_reports_last_deal_and_manual_sync_request(): void
    {
        $this->push(['deals' => [$this->deal('1001', '5001', 'buy', 'in', '0.10', '2650.00')]]);
        $this->account->forceFill(['sync_requested_at' => now()->addSecond()])->save();

        $this->withToken($this->token)->getJson('/api/v1/sync/status')->assertOk()->assertJson([
            'account' => '81234567',
            'connection_status' => 'connected',
            'sync_requested' => true,
            'last_deal_at' => '2026-11-20T10:00:00+00:00',
        ]);

        $this->travel(5)->seconds();
        $this->push(['trigger' => 'manual']);
        $this->assertNull($this->account->fresh()->sync_requested_at);
        $this->assertSame('manual', BrokerSyncRun::withoutGlobalScopes()->latest('id')->first()->trigger);
    }

    public function test_tokens_are_isolated_between_accounts_and_users(): void
    {
        $other = User::factory()->create();
        [$otherAccount, $otherToken] = $this->connectedAccount($other, '20001234', 'XMGlobal-MT5 6', 'xm');

        // The other user's token with this account's login is refused.
        $this->push(['deals' => [$this->deal('1001', '5001', 'buy', 'in', '0.10', '2650.00')]], $otherToken)->assertUnprocessable();

        // Same deal ticket on two different accounts is fine and stays separate.
        $this->push(['deals' => [$this->deal('1001', '5001', 'buy', 'in', '0.10', '2650.00')]])->assertOk();
        $this->withToken($otherToken)->postJson('/api/v1/sync', [
            'account' => $this->snapshot(['login' => '20001234', 'server' => 'XMGlobal-MT5 6', 'utc_offset_seconds' => 7200]),
            'deals' => [$this->deal('1001', '5001', 'buy', 'in', '0.50', '2600.00')],
        ])->assertOk();

        $this->assertSame(1, Trade::ownedBy($this->user)->count());
        $this->assertSame(1, Trade::ownedBy($other)->count());
        $this->assertSame('0.1000', Trade::ownedBy($this->user)->sole()->volume);
        $this->assertSame($otherAccount->id, Trade::ownedBy($other)->sole()->trading_account_id);

        // Web UI: the other user cannot see this user's synced trade.
        $mine = Trade::ownedBy($this->user)->sole();
        $this->actingAs($other)->get("/journal/{$mine->public_id}")->assertNotFound();
    }

    public function test_deleted_synced_trade_is_not_brought_back(): void
    {
        $this->push(['deals' => [$this->deal('1001', '5001', 'buy', 'in', '0.10', '2650.00')]]);
        Trade::withoutGlobalScopes()->sole()->delete();

        $this->push(['deals' => [$this->deal('1002', '5001', 'sell', 'out', '0.10', '2660.00', '100.00', 10)]])->assertOk();

        $this->assertSame(0, Trade::ownedBy($this->user)->count());
        $this->assertSame(1, Trade::ownedBy($this->user)->withTrashed()->count());
    }

    public function test_requests_are_rate_limited_per_account(): void
    {
        config(['tradepilot.mt5_bridge.requests_per_minute' => 2]);

        $this->withToken($this->token)->getJson('/api/v1/sync/status')->assertOk();
        $this->withToken($this->token)->getJson('/api/v1/sync/status')->assertOk();
        $this->withToken($this->token)->getJson('/api/v1/sync/status')->assertTooManyRequests();
    }
}
