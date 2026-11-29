<?php

namespace Tests\Feature\ImportExport;

use App\Models\Broker;
use App\Models\Trade;
use App\Models\TradingAccount;
use App\Models\TradingStrategy;
use App\Models\User;
use App\Services\Sync\CsvImportOptions;
use App\Services\Sync\CsvTradeImporter;
use App\Support\CsvWriter;
use Carbon\CarbonImmutable;
use Database\Seeders\BrokerSeeder;
use Database\Seeders\InstrumentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

class ExportTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private TradingAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([BrokerSeeder::class, InstrumentSeeder::class]);
        $this->user = User::factory()->create(['timezone' => 'Asia/Dhaka', 'base_currency' => 'USD']); // UTC+6
        $this->account = $this->account($this->user, 'Exness Raw', 'USD');
    }

    private function account(User $user, string $name, string $currency): TradingAccount
    {
        return TradingAccount::factory()->create([
            'user_id' => $user->id,
            'broker_id' => Broker::where('slug', 'exness')->value('id'),
            'name' => $name,
            'currency' => $currency,
            'initial_balance' => '1000.00',
        ]);
    }

    private function trade(array $attributes = [], ?TradingAccount $account = null): Trade
    {
        $account ??= $this->account;

        return Trade::factory()->create(array_merge([
            'user_id' => $account->user_id,
            'trading_account_id' => $account->id,
            'status' => 'closed',
            'symbol' => 'EURUSD',
            'direction' => 'buy',
            'volume' => '0.5000',
            'open_price' => '1.08500000',
            'close_price' => '1.08750000',
            'stop_loss' => '1.08300000',
            'take_profit' => null,
            'opened_at' => CarbonImmutable::parse('2026-11-20 03:15:00', 'UTC'),
            'closed_at' => CarbonImmutable::parse('2026-11-20 05:40:00', 'UTC'),
            'profit' => '125.00',
            'commission' => '-3.50',
            'swap' => '0.00',
            'risk_amount' => '100.00',
            'emotion' => null,
            'rating' => null,
            'tags' => null,
            'lessons_learned' => null,
        ], $attributes));
    }

    private function seedTrades(): void
    {
        $strategy = TradingStrategy::factory()->create(['user_id' => $this->user->id, 'name' => 'London Breakout']);
        $this->trade(['broker_ticket' => 'T-1', 'trading_strategy_id' => $strategy->id, 'emotion' => 'calm', 'confidence' => 7, 'followed_plan' => true,
            'mistake_tags' => ['fomo'], 'lessons_learned' => '=HYPERLINK("http://evil.test","click")', 'tags' => ['trend']]);
        $this->trade(['broker_ticket' => 'T-2', 'symbol' => 'XAUUSD', 'direction' => 'sell', 'volume' => '0.1000', 'open_price' => '2650.00000000', 'close_price' => '2660.00000000',
            'stop_loss' => null, 'profit' => '-100.00', 'commission' => '-1.00', 'swap' => '-0.35', 'risk_amount' => null,
            'opened_at' => CarbonImmutable::parse('2026-11-25 10:00:00', 'UTC'), 'closed_at' => CarbonImmutable::parse('2026-11-25 12:00:00', 'UTC')]);
        $this->trade(['broker_ticket' => 'T-3', 'status' => 'open', 'closed_at' => null, 'close_price' => null, 'profit' => '0']);
        // Another user's trade must never appear.
        $this->trade(['broker_ticket' => 'SECRET-9'], $this->account(User::factory()->create(), 'Other', 'USD'));
    }

    /**
     * @return list<array<int, string>>
     */
    private function parseCsv(string $content): array
    {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);

        return array_map(fn ($line) => str_getcsv($line, ',', '"', ''), array_values(array_filter(preg_split('/\r\n/', $content))));
    }

    public function test_trade_csv_has_exact_values_user_time_and_injection_protection(): void
    {
        $this->seedTrades();
        $response = $this->actingAs($this->user)->get('/reports/trades.csv')->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment;', $response->headers->get('Content-Disposition'));

        $content = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        $this->assertStringNotContainsString('SECRET-9', $content);

        $rows = $this->parseCsv($content);
        $header = $rows[0];
        $this->assertSame(['Ticket', 'Symbol', 'Type', 'Volume', 'Open time'], array_slice($header, 0, 5));
        $this->assertCount(4, $rows); // header + 3 trades (open trade last)
        $t1 = array_combine($header, $rows[1]);

        $this->assertSame('T-1', $t1['Ticket']);
        $this->assertSame('0.5', $t1['Volume']);
        $this->assertSame('2026-11-20 09:15:00', $t1['Open time']); // 03:15 UTC in Asia/Dhaka
        $this->assertSame('1.0875', $t1['Close price']);
        $this->assertSame(['125.00', '-3.50', '0.00', '121.50'], [$t1['Profit'], $t1['Commission'], $t1['Swap'], $t1['Net profit']]);
        $this->assertSame('1.22', $t1['R multiple']); // 121.50 / 100
        $this->assertSame(['London Breakout', 'calm', '7', 'yes', 'FOMO entry', 'trend'], [$t1['Strategy'], $t1['Emotion before'], $t1['Confidence'], $t1['Followed plan'], $t1['Mistake tags'], $t1['Tags']]);
        $this->assertSame('\'=HYPERLINK("http://evil.test","click")', $t1['Lessons learned']);
        $this->assertSame('Asia/Dhaka', $t1['Time zone']);

        $t2 = array_combine($header, $rows[2]);
        $this->assertSame(['-100.00', '-1.00', '-0.35', '-101.35'], [$t2['Profit'], $t2['Commission'], $t2['Swap'], $t2['Net profit']]);
        $t3 = array_combine($header, $rows[3]);
        $this->assertSame(['open', '', ''], [$t3['Status'], $t3['Close time'], $t3['Net profit']]);
    }

    public function test_csv_filters_by_account_symbol_and_close_date(): void
    {
        $this->seedTrades();
        $this->actingAs($this->user);

        $rows = $this->parseCsv($this->get('/reports/trades.csv?symbol=XAUUSD')->streamedContent());
        $this->assertSame(['T-2'], array_column(array_slice($rows, 1), 0));

        // Close date in the user's time zone: 25 Nov only → T-2 (open trade excluded by a date range)
        $rows = $this->parseCsv($this->get('/reports/trades.csv?from=2026-11-25&to=2026-11-25')->streamedContent());
        $this->assertSame(['T-2'], array_column(array_slice($rows, 1), 0));

        $other = $this->account($this->user, 'Second', 'USD');
        $rows = $this->parseCsv($this->get('/reports/trades.csv?account='.$other->public_id)->streamedContent());
        $this->assertCount(1, $rows);

        // Invalid filter values are ignored, not passed to the query.
        $this->get("/reports/trades.csv?symbol=';drop&from=yesterday")->assertOk();
    }

    public function test_exported_csv_imports_again_with_identical_money_values(): void
    {
        $this->seedTrades();
        $content = $this->actingAs($this->user)->get('/reports/trades.csv')->streamedContent();
        $path = tempnam(sys_get_temp_dir(), 'rt').'.csv';
        file_put_contents($path, $content);

        $importer = app(CsvTradeImporter::class);
        $rows = $importer->read($path);
        $detected = $importer->detect($rows);
        $target = $this->account($this->user, 'Copy', 'USD');
        // Export times are in Asia/Dhaka (UTC+6).
        $run = $importer->importRows($target, $rows, new CsvImportOptions($detected['header_row'], $detected['mapping'], 6 * 3600));

        $this->assertSame(2, $run->created); // the open trade has no close and is reported as invalid
        $copied = Trade::query()->where('trading_account_id', $target->id)->orderBy('opened_at')->get();
        $original = Trade::query()->where('trading_account_id', $this->account->id)->where('status', 'closed')->orderBy('opened_at')->get();
        foreach (['broker_ticket', 'symbol', 'volume', 'open_price', 'close_price', 'stop_loss', 'profit', 'commission', 'swap', 'net_profit'] as $field) {
            $this->assertSame($original->pluck($field)->all(), $copied->pluck($field)->all(), $field);
        }
        $this->assertEquals($original->pluck('opened_at')->map->toIso8601String(), $copied->pluck('opened_at')->map->toIso8601String());
        @unlink($path);
    }

    public function test_excel_report_contains_numeric_summary_and_trades(): void
    {
        $this->seedTrades();
        $response = $this->actingAs($this->user)->get('/reports/performance.xlsx')->assertOk();
        $this->assertSame('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $response->headers->get('Content-Type'));

        $reader = new Reader;
        $reader->open($response->getFile()->getPathname());
        $sheets = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $sheets[$sheet->getName()][] = $row->toArray();
            }
        }
        $reader->close();

        $this->assertSame(['Summary', 'Trades', 'Monthly', 'Strategies', 'Breakdown', 'Psychology'], array_keys($sheets));
        $summary = collect($sheets['Summary'])->filter(fn ($r) => count($r) >= 2)->mapWithKeys(fn ($r) => [$r[0] => $r[1]]);
        $this->assertSame(2, $summary['Closed trades']);
        $this->assertEqualsWithDelta(20.15, $summary['Net profit'], 0.0001); // 121.50 - 101.35
        $this->assertEqualsWithDelta(50.0, $summary['Win rate %'], 0.0001);
        $this->assertCount(3, $sheets['Trades']); // header + 2 closed trades
        $this->assertSame('T-1', $sheets['Trades'][1][0]);
        $this->assertEqualsWithDelta(121.5, $sheets['Trades'][1][14], 0.0001);
        $this->assertSame('London Breakout', $sheets['Strategies'][1][0]);
    }

    public function test_pdf_report_renders_with_and_without_trades(): void
    {
        $this->actingAs($this->user);
        $empty = $this->get('/reports/performance.pdf')->assertOk();
        $this->assertSame('application/pdf', $empty->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $empty->getContent());

        $this->seedTrades();
        $full = $this->get('/reports/performance.pdf')->assertOk();
        $this->assertStringStartsWith('%PDF', $full->getContent());
        $this->assertGreaterThan(strlen($empty->getContent()), strlen($full->getContent()));
    }

    public function test_reports_page_and_guards(): void
    {
        $this->get('/reports')->assertRedirect('/login');
        $this->get('/reports/trades.csv')->assertRedirect('/login');
        $this->get('/reports/performance.pdf')->assertRedirect('/login');

        $this->seedTrades();
        $this->actingAs($this->user)->get('/reports')->assertOk()
            ->assertSee('Download CSV')->assertSee('Download Excel')->assertSee('Download PDF')
            ->assertSee('data-export="csv"', false);
    }

    public function test_csv_writer_escapes_formulas_but_keeps_numbers(): void
    {
        $this->assertSame('-12.50', CsvWriter::cell('-12.50'));
        $this->assertSame("'-cmd", CsvWriter::cell('-cmd'));
        $this->assertSame("'+1+1", CsvWriter::cell('+1+1'));
        $this->assertSame("'@SUM(A1)", CsvWriter::cell('@SUM(A1)'));
        $this->assertSame('yes', CsvWriter::cell(true));
        $this->assertSame('', CsvWriter::cell(null));
    }

    public function test_quick_import_accepts_times_without_seconds(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'q').'.csv';
        file_put_contents($path, "Ticket,Open Time,Type,Volume,Symbol,Open Price,Close Time,Close Price,Profit\n55,2026.11.20 09:15,buy,0.10,EURUSD,1.085,2026.11.20 10:00,1.086,10.00\n");
        $run = app(CsvTradeImporter::class)->import($this->account, $path, 0);
        $this->assertSame(1, $run->created);
        $this->assertSame('2026-11-20 09:15:00', Trade::query()->where('broker_ticket', '55')->first()->opened_at->utc()->format('Y-m-d H:i:s'));
        @unlink($path);
    }
}
