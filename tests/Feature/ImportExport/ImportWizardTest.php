<?php

namespace Tests\Feature\ImportExport;

use App\Enums\TradeSource;
use App\Livewire\Pages\Imports\Wizard;
use App\Models\Broker;
use App\Models\BrokerImportRow;
use App\Models\BrokerSyncRun;
use App\Models\Trade;
use App\Models\TradingAccount;
use App\Models\User;
use Database\Seeders\BrokerSeeder;
use Database\Seeders\InstrumentSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Import wizard with a broker file that uses its own column names,
 * semicolons, decimal commas and day/month/year dates. Expected values are
 * worked out by hand.
 */
class ImportWizardTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private TradingAccount $account;

    private const STATEMENT = <<<'CSV'
Broker statement export
Deal #;Instrument;Side;Lots;Entry Date;Entry;Exit Date;Exit;Fees;Rollover;Gross P&L
1001;EURUSD;Long;0,50;20/11/2026 09:15;1,08500;20/11/2026 11:40;1,08750;-3,50;0;125,00
1002;XAUUSD;Short;0,10;21/11/2026 14:00;2.650,00;21/11/2026 15:30;2.640,50;-1,00;-0,35;95,00
1003;GBPUSD;Sell;0,20;22/11/2026 08:00;1,26000;22/11/2026 09:00;1,26200;0;0;-40,00
1001;EURUSD;Long;0,50;20/11/2026 09:15;1,08500;20/11/2026 11:40;1,08750;-3,50;0;125,00
1004;USDJPY;Hold;0,10;23/11/2026 08:00;150,000;23/11/2026 09:00;150,500;0;0;33,00
1005;EURUSD;Buy;0,10;31/02/2026 08:00;1,08;23/11/2026 09:00;1,09;0;0;10,00
CSV;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed([BrokerSeeder::class, InstrumentSeeder::class]);
        $this->user = User::factory()->create(['timezone' => 'UTC']);
        $this->account = TradingAccount::factory()->create([
            'user_id' => $this->user->id,
            'broker_id' => Broker::where('slug', 'exness')->value('id'),
            'currency' => 'USD',
        ]);
        $this->actingAs($this->user);
    }

    private function upload(string $content, string $offset = '2')
    {
        return Livewire::test(Wizard::class)
            ->set('account', $this->account->public_id)
            ->set('utcOffset', $offset)
            ->set('file', UploadedFile::fake()->createWithContent('statement.csv', $content))
            ->call('readFile')
            ->assertHasNoErrors();
    }

    private function mapped()
    {
        return $this->upload(self::STATEMENT)
            ->assertSet('step', 'map')
            ->assertSet('headerRow', 1)
            // Detected from the header names:
            ->assertSet('mapping.symbol', '1')->assertSet('mapping.type', '2')->assertSet('mapping.volume', '3')
            ->assertSet('mapping.open_price', '5')->assertSet('mapping.close_price', '7')
            ->assertSet('mapping.commission', '8')->assertSet('mapping.swap', '9')
            // Chosen by the user:
            ->set('mapping.ticket', '0')->set('mapping.open_time', '4')->set('mapping.close_time', '6')->set('mapping.profit', '10')
            ->set('dateFormat', 'd/m/Y')
            ->set('decimalComma', true);
    }

    private function existingTrade(array $attributes = []): Trade
    {
        return Trade::factory()->create(array_merge([
            'user_id' => $this->user->id,
            'trading_account_id' => $this->account->id,
            'broker_ticket' => '1003',
            'symbol' => 'GBPUSD',
        ], $attributes));
    }

    public function test_preview_validates_every_row_and_finds_duplicates_without_saving(): void
    {
        $this->existingTrade();

        $component = $this->mapped()->call('preview')->assertHasNoErrors()->assertSet('step', 'preview');
        $analysis = $component->viewData('analysis');

        $this->assertSame(['valid' => 2, 'duplicate' => 2, 'invalid' => 2], $analysis['counts']);
        // 125.00 + 95.00 ; -3.50 - 1.00 ; -0.35 ; net 215.15
        $this->assertSame(['profit' => '220.00', 'commission' => '-4.50', 'swap' => '-0.35', 'net' => '215.15'], $analysis['totals']);

        $byRow = collect($analysis['rows'])->keyBy('rowNumber');
        $this->assertSame('Ticket 1003 is already on this account.', $byRow[5]->error);
        $this->assertSame('Same ticket as row 3.', $byRow[6]->error);
        $this->assertStringContainsString('type "Hold" is not buy or sell', $byRow[7]->error);
        $this->assertStringContainsString('open time "31/02/2026 08:00" is not a valid date', $byRow[8]->error);
        $this->assertSame('2650.00000000', $byRow[4]->data['open_price']); // "2.650,00" with decimal comma

        $component->assertSee('Import 2 trades')->assertSee('Ticket 1003 is already on this account.');
        $this->assertSame(1, Trade::query()->count());
        $this->assertSame(0, BrokerSyncRun::query()->count());
    }

    public function test_import_saves_exact_values_and_a_row_report(): void
    {
        $this->existingTrade();

        $component = $this->mapped()->call('preview')->call('import')->assertSet('step', 'done');

        $eur = Trade::query()->where('broker_ticket', '1001')->firstOrFail();
        $this->assertSame(TradeSource::Csv, $eur->source);
        $this->assertSame('buy', $eur->direction->value);
        $this->assertSame('0.5000', $eur->volume);
        $this->assertSame('1.08500000', $eur->open_price);
        $this->assertSame(['125.00', '-3.50', '0.00', '121.50'], [$eur->profit, $eur->commission, $eur->swap, $eur->net_profit]);
        $this->assertSame('2026-11-20 07:15:00', $eur->opened_at->utc()->format('Y-m-d H:i:s')); // UTC+2 statement
        $this->assertSame('2026-11-20 09:40:00', $eur->closed_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('25.00', $eur->pips);  // (1.08750 - 1.08500) / 0.0001

        $gold = Trade::query()->where('broker_ticket', '1002')->firstOrFail();
        $this->assertSame('sell', $gold->direction->value);
        $this->assertSame(['95.00', '-1.00', '-0.35', '93.65'], [$gold->profit, $gold->commission, $gold->swap, $gold->net_profit]);

        $run = BrokerSyncRun::query()->firstOrFail();
        $this->assertSame([6, 2, 4], [$run->received, $run->created, $run->skipped]);
        $this->assertEquals(['imported' => 2, 'duplicate' => 2, 'invalid' => 2], BrokerImportRow::query()->pluck('status')->countBy()->all());
        $this->assertSame([], Storage::disk('local')->files('users/'.$this->user->id.'/imports'));

        // Row report
        $csv = $this->get(route('imports.report', $run))->assertOk()->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF".'Row,Status,Message,"Ticket / position"', $csv);
        $this->assertStringContainsString('7,invalid,"type ""Hold"" is not buy or sell', $csv);
        $this->assertStringContainsString('6,duplicate,"Same ticket as row 3.",1001', $csv);

        // Importing the same file again only finds duplicates.
        $again = $this->mapped()->call('preview');
        $this->assertSame(['valid' => 0, 'duplicate' => 4, 'invalid' => 2], $again->viewData('analysis')['counts']);
        $again->assertSee('Import 0 trades');
    }

    public function test_files_without_ticket_get_stable_ids_and_match_existing_trades(): void
    {
        // An MT5 trade with its own ticket, same symbol/side/open time/volume as the first CSV row.
        $this->existingTrade(['broker_ticket' => 'P-77', 'symbol' => 'EURUSD', 'direction' => 'buy', 'volume' => '0.5000', 'opened_at' => '2026-11-20 09:15:00', 'source' => 'mt5']);

        $csv = "Symbol,Type,Volume,Open time,Open price,Close time,Close price,Profit\n"
            ."EURUSD,buy,0.50,2026-11-20 09:15:00,1.085,2026-11-20 11:40:00,1.0875,125.00\n"
            ."USDJPY,sell,0.10,2026-11-21 10:00:00,150.500,2026-11-21 11:00:00,150.000,33.00\n";

        $component = $this->upload($csv, '0')->assertSet('mapping.ticket', '')->call('preview');
        $rows = collect($component->viewData('analysis')['rows'])->keyBy('rowNumber');
        $this->assertSame('Matches existing trade #P-77 (same symbol, side, open time and volume).', $rows[2]->error);
        $this->assertMatchesRegularExpression('/^CSV-[0-9A-F]{16}$/', $rows[3]->data['ticket']);

        $component->call('import');
        $ticket = Trade::query()->where('symbol', 'USDJPY')->value('broker_ticket');
        $this->assertSame($rows[3]->data['ticket'], $ticket);

        $second = $this->upload($csv, '0')->call('preview');
        $this->assertSame(['valid' => 0, 'duplicate' => 2, 'invalid' => 0], $second->viewData('analysis')['counts']);
    }

    public function test_mapping_is_validated_and_remembered(): void
    {
        $this->upload(self::STATEMENT)
            ->call('preview')
            ->assertHasErrors(['mapping.open_time', 'mapping.close_time', 'mapping.profit'])
            ->set('mapping.open_time', '4')->set('mapping.close_time', '4')->set('mapping.profit', '10')
            ->call('preview')
            ->assertHasErrors(['mapping.close_time'])
            ->assertSet('step', 'map');

        $this->mapped()->call('preview')->assertSet('step', 'preview');

        // Same header layout next time: the previous choices come back.
        $this->upload(self::STATEMENT)
            ->assertSet('mapping.ticket', '0')
            ->assertSet('mapping.profit', '10')
            ->assertSet('dateFormat', 'd/m/Y')
            ->assertSet('decimalComma', true);
    }

    public function test_upload_rules_and_tenancy(): void
    {
        Livewire::test(Wizard::class)
            ->set('account', $this->account->public_id)
            ->set('file', UploadedFile::fake()->create('photo.png', 10, 'image/png'))
            ->call('readFile')
            ->assertHasErrors(['file']);

        $other = TradingAccount::factory()->create();

        // Another user's import report is not reachable.
        $foreignRun = BrokerSyncRun::query()->forceCreate([
            'public_id' => strtolower((string) Str::ulid()),
            'user_id' => $other->user_id, 'trading_account_id' => $other->id, 'source' => 'csv', 'trigger' => 'import',
            'status' => 'success', 'started_at' => now(),
        ]);
        $this->get(route('imports.report', $foreignRun->public_id))->assertNotFound();

        // Another user's account cannot be chosen.
        $this->expectException(ModelNotFoundException::class);
        Livewire::test(Wizard::class)
            ->set('account', $other->public_id)
            ->set('file', UploadedFile::fake()->createWithContent('s.csv', self::STATEMENT))
            ->call('readFile');
    }

    public function test_page_requires_login_and_renders(): void
    {
        auth()->logout();
        $this->get('/import')->assertRedirect('/login');

        $this->actingAs($this->user)->get('/import')->assertOk()->assertSee('Import trades')->assertSee($this->account->name);
    }
}
