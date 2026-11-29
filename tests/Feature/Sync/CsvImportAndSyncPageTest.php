<?php

namespace Tests\Feature\Sync;

use App\Enums\ConnectionStatus;
use App\Enums\TradeSource;
use App\Livewire\Pages\Accounts\Sync;
use App\Models\Broker;
use App\Models\BrokerImportRow;
use App\Models\BrokerSyncRun;
use App\Models\Trade;
use App\Models\TradingAccount;
use App\Models\User;
use Database\Seeders\BrokerSeeder;
use Database\Seeders\InstrumentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Tests\TestCase;

class CsvImportAndSyncPageTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private TradingAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([BrokerSeeder::class, InstrumentSeeder::class]);
        $this->user = User::factory()->create();
        $this->account = TradingAccount::factory()->create([
            'user_id' => $this->user->id,
            'broker_id' => Broker::where('slug', 'xm')->value('id'),
            'platform' => 'mt5',
            'connector' => 'csv',
            'currency' => 'USD',
        ]);
    }

    private function csv(string $content, string $name = 'statement.csv'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $content);
    }

    private function import(string $content, string $offset = '0')
    {
        return Livewire::actingAs($this->user)->test(Sync::class, ['account' => $this->account])
            ->set('file', $this->csv($content))
            ->set('utcOffset', $offset)
            ->call('import');
    }

    public function test_template_csv_imports_trades_with_calculations(): void
    {
        $this->import(file_get_contents(base_path('bridge/csv/tradepilot_import_template.csv')))->assertHasNoErrors();

        $this->assertSame(2, Trade::ownedBy($this->user)->count());
        $gold = Trade::ownedBy($this->user)->where('broker_ticket', '50012345')->sole();
        $this->assertSame(TradeSource::Csv, $gold->source);
        $this->assertSame('250.00', $gold->profit);
        $this->assertSame('248.60', $gold->net_profit);
        $this->assertSame('100.00', $gold->risk_amount); // (2650 − 2645) × 100 × 0.20
        $this->assertSame('2.49', $gold->r_multiple);
        $this->assertSame('2026-11-20 09:15:00', $gold->opened_at->utc()->format('Y-m-d H:i:s'));

        $eur = Trade::ownedBy($this->user)->where('broker_ticket', '50012346')->sole();
        $this->assertSame('sell', $eur->direction->value);
        $this->assertSame('492.15', $eur->net_profit);

        $run = BrokerSyncRun::ownedBy($this->user)->sole();
        $this->assertSame('success', $run->status);
        $this->assertSame(2, $run->created);
        $this->assertSame(2, BrokerImportRow::ownedBy($this->user)->where('status', 'imported')->count());
        $this->assertNotNull($this->account->fresh()->last_synced_at);
    }

    public function test_reimporting_the_same_file_skips_duplicates(): void
    {
        $content = file_get_contents(base_path('bridge/csv/tradepilot_import_template.csv'));
        $this->import($content);
        $this->import($content)->assertHasNoErrors();

        $this->assertSame(2, Trade::ownedBy($this->user)->count());
        $second = BrokerSyncRun::ownedBy($this->user)->latest('id')->first();
        $this->assertSame(0, $second->created);
        $this->assertSame(2, $second->skipped);
        $this->assertSame(2, BrokerImportRow::ownedBy($this->user)->where('status', 'duplicate')->count());
    }

    public function test_mt5_report_positions_table_with_repeated_headers_and_server_time(): void
    {
        // Saved from the MT5 "Report" (XML → CSV): title rows, Positions table, then Orders.
        $csv = <<<'CSV'
Trade History Report;;;;;;;;;;;;
Name:;Demo;;;;;;;;;;;
Positions;;;;;;;;;;;;
Time;Position;Symbol;Type;Volume;Price;S / L;T / P;Time;Price;Commission;Swap;Profit
2026.11.20 11:15:00;700100;GOLD;buy;0.10;2650.00;;;2026.11.20 13:15:00;2655.50;0.00;0.00;55.00
2026.11.20 12:00:00;700101;EURUSD.;sell;1;1.09500;1.10000;1.09000;2026.11.20 14:30:00;1.09000;-7.00;0.00;500.00
2026.11.21 08:00:00;700102;EURUSD.;balance;;;;;;;;;100.00
Orders;;;;;;;;;;;;
Open Time;Order;Symbol;Type;Volume;Price;S / L;T / P;Time;State;;Comment;
2026.11.20 11:15:00;800100;GOLD;buy;0.10 / 0.10;market;;;2026.11.20 11:15:00;filled;;;
CSV;

        $this->import($csv, '2')->assertHasNoErrors();

        $this->assertSame(2, Trade::ownedBy($this->user)->count());
        $gold = Trade::ownedBy($this->user)->where('broker_ticket', '700100')->sole();
        $this->assertSame('XAUUSD', $gold->symbol); // GOLD alias
        $this->assertSame('2655.50000000', $gold->close_price);
        // Server time UTC+2 → 09:15 UTC
        $this->assertSame('2026-11-20 09:15:00', $gold->opened_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('EURUSD', Trade::ownedBy($this->user)->where('broker_ticket', '700101')->value('symbol'));

        // The balance row is recorded as invalid, the Orders table is ignored.
        $run = BrokerSyncRun::ownedBy($this->user)->sole();
        $this->assertSame('partial', $run->status);
        $this->assertSame(3, $run->received);
        $this->assertStringContainsString('balance', $run->warnings[0]);
    }

    public function test_invalid_rows_are_reported_without_blocking_valid_ones(): void
    {
        $csv = "Ticket,Open Time,Type,Volume,Symbol,Open Price,Close Time,Close Price,Profit\n"
            ."1,2026.11.20 09:00:00,buy,0.10,EURUSD,1.09000,2026.11.20 10:00:00,1.09100,10.00\n"
            ."2,not-a-date,buy,0.10,EURUSD,1.09000,2026.11.20 10:00:00,1.09100,10.00\n"
            ."3,2026.11.20 09:00:00,buy,0,EURUSD,1.09000,2026.11.20 10:00:00,1.09100,10.00\n"
            ."4,2026.11.20 11:00:00,buy,0.10,EURUSD,1.09000,2026.11.20 10:00:00,1.09100,10.00\n"
            ."1,2026.11.20 09:00:00,buy,0.10,EURUSD,1.09000,2026.11.20 10:00:00,1.09100,10.00\n";

        $this->import($csv)->assertHasNoErrors();

        $this->assertSame(['1'], Trade::ownedBy($this->user)->pluck('broker_ticket')->all());
        $statuses = BrokerImportRow::ownedBy($this->user)->orderBy('row_number')->pluck('status')->all();
        $this->assertSame(['imported', 'invalid', 'invalid', 'invalid', 'duplicate'], $statuses);
    }

    public function test_file_without_a_trade_table_is_rejected(): void
    {
        $this->import("name,email\nfoo,bar\n")->assertHasErrors(['file']);
        $this->assertSame(0, Trade::ownedBy($this->user)->count());
    }

    public function test_non_csv_upload_is_rejected(): void
    {
        Livewire::actingAs($this->user)->test(Sync::class, ['account' => $this->account])
            ->set('file', UploadedFile::fake()->image('chart.png'))
            ->call('import')
            ->assertHasErrors(['file']);
    }

    public function test_sync_page_shows_bridge_status_and_requests_a_sync(): void
    {
        $this->account->forceFill([
            'connector' => 'mt5',
            'connection_status' => ConnectionStatus::Connected,
            'last_synced_at' => now()->subMinutes(30),
            'last_heartbeat_at' => now()->subMinutes(30),
            'last_sync_error' => null,
        ])->save();

        $this->actingAs($this->user)->get(route('accounts.sync', $this->account))
            ->assertOk()
            ->assertSee('MT5 bridge')
            ->assertSee('Not reporting')
            ->assertSee(url('/api/v1/sync'));

        Livewire::actingAs($this->user)->test(Sync::class, ['account' => $this->account])->call('requestSync');
        $this->assertNotNull($this->account->fresh()->sync_requested_at);
    }

    public function test_csv_accounts_cannot_request_bridge_syncs(): void
    {
        Livewire::actingAs($this->user)->test(Sync::class, ['account' => $this->account])
            ->call('requestSync')->assertForbidden();
    }

    public function test_other_users_cannot_open_the_sync_page_or_import(): void
    {
        $other = User::factory()->create();
        $this->actingAs($other)->get(route('accounts.sync', $this->account))->assertNotFound();

        // Even with the model handed over directly, the policy refuses it.
        Livewire::actingAs($other)->test(Sync::class, ['account' => $this->account])->assertForbidden();
    }

    public function test_bridge_files_download_and_unknown_files_404(): void
    {
        $this->actingAs($this->user);
        $this->get(route('bridge.download', 'tradepilot_bridge.py'))->assertOk()->assertDownload('tradepilot_bridge.py');
        $this->get(route('bridge.download', 'TradePilotExporter.mq5'))->assertOk();
        $this->get('/bridge/download/..%2F.env')->assertNotFound();
        $this->get(route('bridge.download', 'config.ini'))->assertNotFound();
    }

    public function test_bridge_sources_contain_no_trading_calls(): void
    {
        $ea = file_get_contents(base_path('bridge/mql5/TradePilotExporter.mq5'));
        foreach (['OrderSend', 'CTrade', 'PositionClose', 'OrderSendAsync', 'PositionModify'] as $call) {
            $this->assertStringNotContainsString($call, $ea);
        }

        $py = file_get_contents(base_path('bridge/python/tradepilot_bridge.py'));
        foreach (['order_send', 'order_check'] as $call) {
            $this->assertStringNotContainsString($call, $py);
        }
    }
}
