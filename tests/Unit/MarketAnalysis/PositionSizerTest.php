<?php

namespace Tests\Unit\MarketAnalysis;

use App\Models\Instrument;
use App\Services\MarketAnalysis\PositionSizer;
use Tests\TestCase;

/** Lot sizes worked out by hand. */
class PositionSizerTest extends TestCase
{
    private function fx(string $symbol, string $pip = '0.0001', string $contract = '100000', int $digits = 5): Instrument
    {
        return new Instrument([
            'symbol' => $symbol, 'name' => $symbol, 'asset_class' => 'forex', 'base_currency' => substr($symbol, 0, 3),
            'quote_currency' => substr($symbol, 3, 3), 'contract_size' => $contract, 'pip_size' => $pip, 'price_digits' => $digits,
            'min_lot' => '0.01', 'lot_step' => '0.01',
        ]);
    }

    public function test_eurusd_one_percent_with_a_20_pip_stop(): void
    {
        // risk 100 USD; loss per lot = 0.0020 × 100000 = 200 USD → 0.50 lots
        $r = (new PositionSizer)->size($this->fx('EURUSD'), 'USD', '10000', '1', 'buy', '1.10000', '1.09800', '1.10400');

        $this->assertTrue($r['ok']);
        $this->assertSame('100.00', $r['risk_money']);
        $this->assertSame('20.0', $r['stop_pips']);
        $this->assertSame('40.0', $r['target_pips']);
        $this->assertSame('2.00', $r['risk_reward']);
        $this->assertSame('200.00', $r['loss_per_lot']);
        $this->assertSame('0.50', $r['lots']);
        $this->assertSame('100.00', $r['actual_risk']);
        $this->assertSame('200.00', $r['reward']);
        $this->assertSame([], $r['warnings']);
    }

    public function test_gold_lots_are_rounded_down_never_up(): void
    {
        $gold = $this->fx('XAUUSD', '0.1', '100', 2);
        // risk 100; stop 3.33 × 100 = 333 per lot → 0.3003 → 0.30 lots → 99.90 at risk
        $r = (new PositionSizer)->size($gold, 'USD', '5000', '2', 'buy', '2001.60', '1998.27', '2028.70');

        $this->assertSame('0.30', $r['lots']);
        $this->assertSame('0.3003', $r['raw_lots']);
        $this->assertSame('99.90', $r['actual_risk']);
        $this->assertSame('33.3', $r['stop_pips']);
        $this->assertSame('8.14', $r['risk_reward']);
        $this->assertSame('813.00', $r['reward']); // 27.10 × 100 × 0.30
    }

    public function test_usdjpy_converts_with_the_entry_price(): void
    {
        // loss per lot = 0.500 × 100000 ÷ 150 = 333.33 USD → 100 ÷ 333.33 = 0.30 lots → 100.00
        $r = (new PositionSizer)->size($this->fx('USDJPY', '0.01', '100000', 3), 'USD', '10000', '1', 'sell', '150.000', '150.500');

        $this->assertSame('50.0', $r['stop_pips']);
        $this->assertSame('333.33', $r['loss_per_lot']);
        $this->assertSame('0.30', $r['lots']);
        $this->assertSame('100.00', $r['actual_risk']);
        $this->assertNull($r['risk_reward']);
    }

    public function test_cross_pair_needs_a_conversion_rate(): void
    {
        $eurgbp = $this->fx('EURGBP');
        $without = (new PositionSizer)->size($eurgbp, 'USD', '10000', '1', 'buy', '0.85000', '0.84800');
        $this->assertNull($without['lots']);
        $this->assertStringContainsString('GBP→USD conversion rate', $without['warnings'][0]);

        // loss per lot = 0.0020 × 100000 × 1.25 = 250 → 0.40 lots
        $with = (new PositionSizer)->size($eurgbp, 'USD', '10000', '1', 'buy', '0.85000', '0.84800', null, '1.25');
        $this->assertSame('0.40', $with['lots']);
        $this->assertSame('100.00', $with['actual_risk']);
    }

    public function test_risk_too_small_for_the_minimum_lot_is_explained(): void
    {
        // risk 1 USD, a 50 pip stop costs 5 USD at 0.01 lots
        $r = (new PositionSizer)->size($this->fx('EURUSD'), 'USD', '100', '1', 'buy', '1.10000', '1.09500');

        $this->assertSame('0', $r['lots']);
        $this->assertStringContainsString('minimum lot (0.01) would risk 5.00 USD', $r['warnings'][0]);
    }

    public function test_invalid_plans_are_refused(): void
    {
        $sizer = new PositionSizer;
        $eurusd = $this->fx('EURUSD');

        $this->assertFalse($sizer->size($eurusd, 'USD', '10000', '1', 'buy', '1.10000', '1.10100')['ok']); // SL above a buy
        $this->assertFalse($sizer->size($eurusd, 'USD', '10000', '1', 'sell', '1.10000', '1.09900')['ok']); // SL below a sell
        $this->assertFalse($sizer->size($eurusd, 'USD', '10000', '0', 'buy', '1.10000', '1.09900')['ok']);
        $this->assertFalse($sizer->size($eurusd, 'USD', '10000', '101', 'buy', '1.10000', '1.09900')['ok']);
        $this->assertFalse($sizer->size($eurusd, 'USD', 'abc', '1', 'buy', '1.10000', '1.09900')['ok']);

        $wrongTp = $sizer->size($eurusd, 'USD', '10000', '1', 'buy', '1.10000', '1.09900', '1.09000');
        $this->assertTrue($wrongTp['ok']);
        $this->assertNull($wrongTp['risk_reward']);
        $this->assertStringContainsString('wrong side', $wrongTp['warnings'][0]);
    }
}
