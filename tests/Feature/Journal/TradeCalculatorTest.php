<?php

namespace Tests\Feature\Journal;

use App\Enums\TradeDirection;
use App\Models\Instrument;
use App\Models\Trade;
use App\Models\User;
use App\Services\Trading\TradeCalculator;
use App\Services\Trading\TradeInput;
use Database\Seeders\InstrumentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Every expected value below is worked out by hand in the comment beside it.
 */
class TradeCalculatorTest extends TestCase
{
    use RefreshDatabase;

    private TradeCalculator $calc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(InstrumentSeeder::class);
        $this->calc = new TradeCalculator;
    }

    private function spec(string $symbol): Instrument
    {
        return Instrument::whereNull('user_id')->where('symbol', $symbol)->firstOrFail();
    }

    public static function pnlCases(): array
    {
        return [
            // (1.09452 − 1.09199) × 100000 × 0.20 = 50.60; net = 50.60 − 1.40 = 49.20
            'EURUSD buy win' => ['EURUSD', 'buy', '0.20', '1.09199', '1.09452', '-1.40', '0', 'USD', null, '50.60', '49.20', '25.30'],
            // sell: (1.27000 − 1.26500) × 100000 × 1 = 500.00
            'GBPUSD sell win' => ['GBPUSD', 'sell', '1', '1.27000', '1.26500', '-7.00', '-2.15', 'USD', null, '500.00', '490.85', '50.00'],
            // XAUUSD: (2650.50 − 2660.00) × 100 × 0.10 = −95.00 (loss on buy)
            'XAUUSD buy loss' => ['XAUUSD', 'buy', '0.10', '2660.00', '2650.50', '0', '0', 'USD', null, '-95.00', '-95.00', '-95.00'],
            // XAUUSD sell 2 lots: (2700 − 2690.25) × 100 × 2 = 1950.00
            'XAUUSD sell win' => ['XAUUSD', 'sell', '2', '2700.00', '2690.25', '0', '-12.40', 'USD', null, '1950.00', '1937.60', '97.50'],
            // USDJPY buy: (151.624 − 151.349) × 100000 × 0.5 = 13750 JPY ÷ 151.624 = 90.6848… → 90.68
            'USDJPY buy (base = account)' => ['USDJPY', 'buy', '0.50', '151.349', '151.624', '-3.50', '0', 'USD', null, '90.68', '87.18', '27.50'],
            // BTCUSD: (95500 − 94000) × 1 × 0.05 = 75.00
            'BTCUSD buy win' => ['BTCUSD', 'buy', '0.05', '94000.00', '95500.00', '0', '-0.80', 'USD', null, '75.00', '74.20', '1500.00'],
            // NAS100: (21000 − 21150.5) × 1 × 3 = −451.50 (buy loss)
            'NAS100 buy loss' => ['NAS100', 'buy', '3', '21150.5', '21000', '0', '0', 'USD', null, '-451.50', '-451.50', '-150.50'],
            // GER40 (EUR quote) with EURUSD 1.0850: (18100 − 18000) × 1 × 1 × 1.085 = 108.50
            'GER40 with conversion' => ['GER40', 'buy', '1', '18000', '18100', '0', '0', 'USD', '1.0850', '108.50', '108.50', '100.00'],
            // EURGBP for a USD account at GBPUSD 1.27: (0.83500 − 0.83000) × 100000 × 1 × 1.27 = 635.00
            'EURGBP cross with conversion' => ['EURGBP', 'buy', '1', '0.83000', '0.83500', '0', '0', 'USD', '1.27', '635.00', '635.00', '50.00'],
            // EURUSD on a EUR account (base = account): (1.1 − 1.0) × 100000 × 1 = 10000 USD ÷ 1.1 = 9090.909… → 9090.91
            'EURUSD on EUR account' => ['EURUSD', 'buy', '1', '1.00000', '1.10000', '0', '0', 'EUR', null, '9090.91', '9090.91', '1000.00'],
            // Huge size must not overflow: (2700 − 2600) × 100 × 1000 lots = 10,000,000.00
            'large size no overflow' => ['XAUUSD', 'buy', '1000', '2600', '2700', '0', '0', 'USD', null, '10000000.00', '10000000.00', '1000.00'],
            // Rounding half up: (1.000005 − 1) × 100000 × 1 = 0.50 exactly; 0.005 case below
            'half-up rounding' => ['EURUSD', 'buy', '0.01', '1.00000', '1.000005', '0', '0', 'USD', null, '0.01', '0.01', '0.05'],
        ];
    }

    #[DataProvider('pnlCases')]
    public function test_profit_calculation(string $symbol, string $dir, string $vol, string $entry, string $exit, string $comm, string $swap, string $ccy, ?string $rate, string $gross, string $net, string $pips): void
    {
        $result = $this->calc->calculate(new TradeInput(TradeDirection::from($dir), $vol, $entry, $exit, commission: $comm, swap: $swap, conversionRate: $rate), $this->spec($symbol), $ccy);

        $this->assertSame($gross, $result->grossProfit, 'gross');
        $this->assertSame($net, $result->netProfit, 'net');
        $this->assertSame($pips, $result->pips, 'pips');
    }

    public function test_risk_and_r_multiple(): void
    {
        // Risk: (1.10000 − 1.09800) × 100000 × 0.5 = 100.00
        // Gross: (1.10400 − 1.10000) × 100000 × 0.5 = 200.00, net = 200 − 3.50 = 196.50, R = 1.965 → 1.97
        $r = $this->calc->calculate(new TradeInput(TradeDirection::Buy, '0.5', '1.10000', '1.10400', '1.09800', '1.10600', '-3.50'), $this->spec('EURUSD'), 'USD');

        $this->assertSame('100.00', $r->riskAmount);
        $this->assertSame('196.50', $r->netProfit);
        $this->assertSame('1.97', $r->rMultiple);
        $this->assertSame('3.00', $r->plannedRiskReward); // 0.006 / 0.002
        $this->assertSame([], $r->warnings);
    }

    public function test_full_stop_loss_is_minus_one_r(): void
    {
        // Sell XAUUSD 0.2 @2650, SL 2660 → risk 10 × 100 × 0.2 = 200; stopped at 2660 → −200 → −1.00R
        $r = $this->calc->calculate(new TradeInput(TradeDirection::Sell, '0.2', '2650', '2660', '2660'), $this->spec('XAUUSD'), 'USD');

        $this->assertSame('200.00', $r->riskAmount);
        $this->assertSame('-200.00', $r->netProfit);
        $this->assertSame('-1.00', $r->rMultiple);
    }

    public function test_usdjpy_risk_uses_entry_price_for_conversion(): void
    {
        // Sell 0.5 @151.349, SL 151.600 → 0.251 × 50000 = 12550 JPY ÷ 151.349 = 82.9209… → 82.92
        $r = $this->calc->calculate(new TradeInput(TradeDirection::Sell, '0.50', '151.349', '151.624', '151.600'), $this->spec('USDJPY'), 'USD');

        $this->assertSame('82.92', $r->riskAmount);
        $this->assertSame('-90.68', $r->grossProfit);
        $this->assertSame('-1.09', $r->rMultiple); // −90.68 / 82.92 = −1.0936
    }

    public function test_manual_overrides(): void
    {
        $r = $this->calc->calculate(new TradeInput(TradeDirection::Buy, '1', '1.1', '1.2', commission: '-5', swap: '1.25', grossProfitOverride: '9999.99', riskAmountOverride: '-500'), $this->spec('EURUSD'), 'USD');

        $this->assertSame('9999.99', $r->grossProfit);
        $this->assertSame('9996.24', $r->netProfit);
        $this->assertSame('500.00', $r->riskAmount, 'Risk is always positive.');
        $this->assertSame('19.99', $r->rMultiple); // 9996.24 / 500 = 19.99248
    }

    public function test_missing_conversion_rate_returns_null_with_warning(): void
    {
        $r = $this->calc->calculate(new TradeInput(TradeDirection::Buy, '1', '18000', '18100'), $this->spec('GER40'), 'USD');

        $this->assertNull($r->grossProfit);
        $this->assertNull($r->netProfit);
        $this->assertSame('100.00', $r->pips);
        $this->assertNotEmpty($r->warnings);
    }

    public function test_wrong_side_stop_and_target_are_flagged(): void
    {
        $r = $this->calc->calculate(new TradeInput(TradeDirection::Buy, '1', '1.1000', '1.1050', '1.1100', '1.0900'), $this->spec('EURUSD'), 'USD');

        $this->assertNull($r->riskAmount);
        $this->assertNull($r->rMultiple);
        $this->assertCount(2, $r->warnings);
    }

    public function test_open_trade_has_no_profit_but_has_risk(): void
    {
        $r = $this->calc->calculate(new TradeInput(TradeDirection::Buy, '0.1', '2600', null, '2590'), $this->spec('XAUUSD'), 'USD');

        $this->assertNull($r->grossProfit);
        $this->assertSame('100.00', $r->riskAmount);
    }

    public function test_breakeven_trade(): void
    {
        $r = $this->calc->calculate(new TradeInput(TradeDirection::Buy, '1', '1.1', '1.1', '1.09'), $this->spec('EURUSD'), 'USD');

        $this->assertSame('0.00', $r->netProfit);
        $this->assertSame('0.00', $r->rMultiple);
    }

    public function test_user_override_changes_the_calculation(): void
    {
        $user = User::factory()->create();
        $custom = new Instrument(['symbol' => 'NAS100', 'name' => 'Nasdaq (broker x10)', 'asset_class' => 'index', 'quote_currency' => 'USD', 'contract_size' => '10', 'pip_size' => '1', 'price_digits' => 1]);
        $custom->user_id = $user->id;
        $custom->save();

        $resolved = Instrument::resolveFor($user, 'NAS100');
        $this->assertTrue($resolved->is($custom));

        $r = $this->calc->calculate(new TradeInput(TradeDirection::Buy, '1', '21000', '21010'), $resolved, 'USD');
        $this->assertSame('100.00', $r->grossProfit); // 10 points × 10 × 1

        // Other users still get the default spec.
        $this->assertNull(Instrument::resolveFor(User::factory()->create(), 'NAS100')->user_id);
    }

    public static function brokerSymbols(): array
    {
        return [
            ['XAUUSDm', 'XAUUSD'], ['EURUSD.raw', 'EURUSD'], ['GBPUSD#', 'GBPUSD'], ['GOLD', 'XAUUSD'],
            ['USTEC', 'NAS100'], ['BTCUSD', 'BTCUSD'], ['US30.cash', 'US30'], ['eurusd', 'EURUSD'],
        ];
    }

    #[DataProvider('brokerSymbols')]
    public function test_broker_symbol_names_resolve_to_instruments(string $brokerSymbol, string $expected): void
    {
        $this->assertSame($expected, Instrument::resolveFor(User::factory()->create(), $brokerSymbol)?->symbol);
    }

    public function test_unknown_symbol_resolves_to_null(): void
    {
        $this->assertNull(Instrument::resolveFor(User::factory()->create(), 'ZZZ999'));
    }

    public function test_r_multiple_is_recalculated_on_save(): void
    {
        $trade = Trade::factory()->create(['profit' => '300.00', 'commission' => '-10.00', 'swap' => '0', 'risk_amount' => '145.00']);
        $this->assertSame('2.00', $trade->fresh()->r_multiple); // 290 / 145

        $trade->update(['risk_amount' => null]);
        $this->assertNull($trade->fresh()->r_multiple);

        $open = Trade::factory()->open()->create(['risk_amount' => '50.00']);
        $this->assertNull($open->fresh()->r_multiple);
    }
}
