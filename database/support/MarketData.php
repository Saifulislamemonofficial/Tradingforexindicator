<?php

namespace Database\Support;

use App\Enums\TradeDirection;
use App\Support\Decimal;

/**
 * Reference market specs used to generate realistic demo trades.
 * Demo/test data only: production trades always come from the broker.
 *
 * profit (USD) = price move × contract size × lots, converted to USD for
 * USD-base pairs (e.g. USDJPY) by dividing by the close price.
 */
final class MarketData
{
    public const SYMBOLS = [
        'EURUSD' => ['price' => [1.0450, 1.1050], 'digits' => 5, 'contract' => 100000, 'pip' => 0.0001, 'quote_usd' => true, 'commission_per_lot' => 7.0],
        'GBPUSD' => ['price' => [1.2350, 1.3150], 'digits' => 5, 'contract' => 100000, 'pip' => 0.0001, 'quote_usd' => true, 'commission_per_lot' => 7.0],
        'USDJPY' => ['price' => [142.00, 156.00], 'digits' => 3, 'contract' => 100000, 'pip' => 0.01, 'quote_usd' => false, 'commission_per_lot' => 7.0],
        'XAUUSD' => ['price' => [2550.00, 2720.00], 'digits' => 2, 'contract' => 100, 'pip' => 0.1, 'quote_usd' => true, 'commission_per_lot' => 0.0],
        'BTCUSD' => ['price' => [88000.00, 98000.00], 'digits' => 2, 'contract' => 1, 'pip' => 1.0, 'quote_usd' => true, 'commission_per_lot' => 0.0],
    ];

    /** Typical stop distance in pips per symbol. */
    private const STOP_PIPS = ['EURUSD' => [12, 30], 'GBPUSD' => [15, 35], 'USDJPY' => [15, 35], 'XAUUSD' => [40, 120], 'BTCUSD' => [300, 900]];

    /**
     * @return array{open_price: string, close_price: string, stop_loss: string, take_profit: string, profit: string, commission: string, risk_amount: string}
     */
    public static function simulate(string $symbol, TradeDirection $direction, string $volume, bool $win, ?float $rr = null): array
    {
        $spec = self::SYMBOLS[$symbol];
        $lots = (float) $volume;
        $sign = $direction === TradeDirection::Buy ? 1 : -1;

        $open = self::randomFloat($spec['price'][0], $spec['price'][1]);
        $stopPips = mt_rand(...self::STOP_PIPS[$symbol]);
        $stopDistance = $stopPips * $spec['pip'];
        $rr ??= self::randomFloat(1.2, 2.8);
        $tpDistance = $stopDistance * $rr;

        // Winners usually close at or near TP; losers at or near SL.
        $move = $win
            ? $tpDistance * self::randomFloat(0.55, 1.0)
            : -$stopDistance * self::randomFloat(0.6, 1.0);

        // Round to broker precision first so P&L matches the stored prices exactly.
        $open = round($open, $spec['digits']);
        $close = round($open + $sign * $move, $spec['digits']);
        $profit = self::usd(($close - $open) * $sign, $spec, $lots, $close);
        $risk = self::usd($stopDistance, $spec, $lots, $open);

        return [
            'open_price' => self::price($open, $spec['digits']),
            'close_price' => self::price($close, $spec['digits']),
            'stop_loss' => self::price($open - $sign * $stopDistance, $spec['digits']),
            'take_profit' => self::price($open + $sign * $tpDistance, $spec['digits']),
            'profit' => $profit,
            'commission' => self::money(-$spec['commission_per_lot'] * $lots),
            'risk_amount' => $risk,
        ];
    }

    public static function floatingProfit(string $symbol, TradeDirection $direction, string $volume, string $openPrice, string $currentPrice): string
    {
        $spec = self::SYMBOLS[$symbol];
        $sign = $direction === TradeDirection::Buy ? 1 : -1;

        return self::usd(((float) $currentPrice - (float) $openPrice) * $sign, $spec, (float) $volume, (float) $currentPrice);
    }

    private static function usd(float $priceMove, array $spec, float $lots, float $rate): string
    {
        $value = $priceMove * $spec['contract'] * $lots;

        return self::money($spec['quote_usd'] ? $value : $value / $rate);
    }

    private static function money(float $value): string
    {
        return Decimal::sum([number_format($value, 4, '.', '')]);
    }

    private static function price(float $value, int $digits): string
    {
        return number_format($value, $digits, '.', '');
    }

    private static function randomFloat(float $min, float $max): float
    {
        return $min + (mt_rand() / mt_getrandmax()) * ($max - $min);
    }
}
