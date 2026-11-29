<?php

namespace Database\Seeders;

use App\Models\Instrument;
use Illuminate\Database\Seeder;

/**
 * Global default contract specifications (typical MT5 values). Brokers can
 * differ, especially for indices and crypto: users can override any symbol
 * on the Instruments page. Idempotent; safe in production.
 */
class InstrumentSeeder extends Seeder
{
    public function run(): void
    {
        $fx = fn (string $s, string $name, int $digits = 5) => [
            $s, $name, 'forex', substr($s, 0, 3), substr($s, 3, 3), '100000', $digits === 3 ? '0.01' : '0.0001', $digits,
        ];

        $rows = [
            $fx('EURUSD', 'Euro vs US Dollar'),
            $fx('GBPUSD', 'British Pound vs US Dollar'),
            $fx('AUDUSD', 'Australian Dollar vs US Dollar'),
            $fx('NZDUSD', 'New Zealand Dollar vs US Dollar'),
            $fx('USDCAD', 'US Dollar vs Canadian Dollar'),
            $fx('USDCHF', 'US Dollar vs Swiss Franc'),
            $fx('USDJPY', 'US Dollar vs Japanese Yen', 3),
            $fx('EURJPY', 'Euro vs Japanese Yen', 3),
            $fx('GBPJPY', 'British Pound vs Japanese Yen', 3),
            $fx('EURGBP', 'Euro vs British Pound'),
            ['XAUUSD', 'Gold vs US Dollar', 'metal', 'XAU', 'USD', '100', '0.1', 2],
            ['XAGUSD', 'Silver vs US Dollar', 'metal', 'XAG', 'USD', '5000', '0.01', 3],
            ['BTCUSD', 'Bitcoin vs US Dollar', 'crypto', 'BTC', 'USD', '1', '1', 2],
            ['ETHUSD', 'Ethereum vs US Dollar', 'crypto', 'ETH', 'USD', '1', '0.1', 2],
            ['US30', 'Dow Jones 30 (cash)', 'index', null, 'USD', '1', '1', 1],
            ['NAS100', 'Nasdaq 100 (cash)', 'index', null, 'USD', '1', '1', 1],
            ['SPX500', 'S&P 500 (cash)', 'index', null, 'USD', '1', '0.1', 2],
            ['GER40', 'Germany 40 (cash)', 'index', null, 'EUR', '1', '1', 1],
            ['UK100', 'UK 100 (cash)', 'index', null, 'GBP', '1', '1', 1],
        ];

        foreach ($rows as [$symbol, $name, $class, $base, $quote, $contract, $pip, $digits]) {
            $instrument = Instrument::query()->firstOrNew(['user_id' => null, 'symbol' => $symbol]);
            $instrument->fill([
                'symbol' => $symbol, 'name' => $name, 'asset_class' => $class, 'base_currency' => $base,
                'quote_currency' => $quote, 'contract_size' => $contract, 'pip_size' => $pip, 'price_digits' => $digits,
                'min_lot' => '0.01', 'lot_step' => '0.01', 'is_active' => true,
            ])->save();
        }
    }
}
