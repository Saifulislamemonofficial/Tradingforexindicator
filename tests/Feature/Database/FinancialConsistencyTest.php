<?php

namespace Tests\Feature\Database;

use App\Enums\TradeStatus;
use App\Models\Trade;
use App\Models\TradingAccount;
use App\Models\User;
use App\Services\Analytics\PerformanceAnalytics;
use App\Services\Analytics\PerformanceFilters;
use App\Support\Decimal;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The same money must come out the same everywhere: the database rows, the
 * dashboard totals, every chart breakdown and the CSV export.
 */
class FinancialConsistencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_breakdowns_add_up_to_the_database_totals(): void
    {
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
        $demo = User::query()->where('email', 'demo@tradepilot.test')->sole();
        $this->actingAs($demo);
        $analytics = app(PerformanceAnalytics::class);

        $currencies = TradingAccount::query()->ownedBy($demo)->pluck('currency')->unique();
        $this->assertNotEmpty($currencies);

        foreach ($currencies as $currency) {
            $closed = Trade::query()->ownedBy($demo)->where('status', TradeStatus::Closed->value)
                ->whereIn('trading_account_id', TradingAccount::query()->ownedBy($demo)->where('currency', $currency)->pluck('id'))
                ->pluck('net_profit')->all();
            $expected = Decimal::sum($closed);

            $report = $analytics->report($demo, new PerformanceFilters(currency: $currency));
            $m = $report['metrics'];
            $this->assertSame(count($closed), $m['total'], $currency);
            $this->assertSame($expected, $m['net_profit'], "$currency net P/L");
            $this->assertSame($m['wins'] + $m['losses'] + $m['breakeven'], $m['total']);
            $this->assertSame($expected, Decimal::sum([$m['gross_profit'], '-'.ltrim($m['gross_loss'], '-')]), 'gross profit - gross loss = net');

            foreach (['monthly', 'daily'] as $chart) {
                $this->assertSame($expected, Decimal::sum($report['charts'][$chart]['values']), "$currency $chart chart");
            }
            foreach (['symbol', 'broker', 'session', 'direction', 'strategy'] as $group) {
                $this->assertSame($expected, Decimal::sum($report['charts'][$group]['values']), "$currency by $group");
                $this->assertSame(count($closed), array_sum($report['charts'][$group]['trades']), "$currency $group trade count");
            }
            $last = end($report['charts']['equity']['values']);
            $this->assertSame(Decimal::sum([$report['starting_balance'], $expected]), Decimal::sum([$last]), "$currency equity curve ends at start + net");
        }
    }

    public function test_csv_export_matches_the_database(): void
    {
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
        $demo = User::query()->where('email', 'demo@tradepilot.test')->sole();

        $csv = $this->actingAs($demo)->get(route('reports.trades-csv'))->assertOk()->streamedContent();
        $rows = array_map('str_getcsv', array_filter(explode("\n", trim($csv))));
        $header = array_map(fn ($h) => strtolower(trim($h, "\xEF\xBB\xBF \"")), array_shift($rows));
        $col = array_search('net profit', $header, true);
        $this->assertNotFalse($col, 'CSV has a Net profit column: '.implode(',', $header));

        $this->assertCount(Trade::query()->ownedBy($demo)->count(), $rows);
        $this->assertSame(
            Decimal::sum(Trade::query()->ownedBy($demo)->where('status', TradeStatus::Closed->value)->pluck('net_profit')->all()), // open trades have no final P/L
            Decimal::sum(array_map(fn ($r) => $r[$col] === '' ? '0' : $r[$col], $rows)),
        );
    }
}
