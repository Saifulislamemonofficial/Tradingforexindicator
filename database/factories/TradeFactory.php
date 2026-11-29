<?php

namespace Database\Factories;

use App\Enums\TradeDirection;
use App\Enums\TradeSource;
use App\Enums\TradeStatus;
use App\Models\Trade;
use App\Models\TradingAccount;
use App\Models\User;
use Database\Support\MarketData;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Generates internally consistent trades: profit is derived from the price
 * move, volume and contract size (see Database\Support\MarketData).
 *
 * @extends Factory<Trade>
 */
class TradeFactory extends Factory
{
    public function definition(): array
    {
        $symbol = fake()->randomElement(array_keys(MarketData::SYMBOLS));
        $direction = fake()->randomElement(TradeDirection::cases());
        $volume = fake()->randomElement(['0.01', '0.05', '0.10', '0.20', '0.50']);
        $opened = fake()->dateTimeBetween('-60 days', '-1 hour');
        $closed = (clone $opened)->modify('+'.fake()->numberBetween(5, 600).' minutes');

        $trade = MarketData::simulate($symbol, $direction, $volume, fake()->boolean(55));

        return [
            'user_id' => User::factory(),
            'trading_account_id' => fn (array $attributes) => TradingAccount::factory()->create(['user_id' => $attributes['user_id']])->id,
            'broker_ticket' => (string) fake()->unique()->numberBetween(100_000_000, 999_999_999),
            'symbol' => $symbol,
            'direction' => $direction,
            'status' => TradeStatus::Closed,
            'source' => TradeSource::Manual,
            'volume' => $volume,
            'open_price' => $trade['open_price'],
            'close_price' => $trade['close_price'],
            'stop_loss' => $trade['stop_loss'],
            'take_profit' => $trade['take_profit'],
            'opened_at' => $opened,
            'closed_at' => $closed,
            'commission' => $trade['commission'],
            'swap' => '0.00',
            'profit' => $trade['profit'],
            'risk_amount' => $trade['risk_amount'],
        ];
    }

    public function open(): static
    {
        return $this->state(['status' => TradeStatus::Open, 'close_price' => null, 'closed_at' => null, 'profit' => '0.00', 'commission' => '0.00']);
    }

    public function withTicket(?string $ticket = null): static
    {
        return $this->state(['broker_ticket' => $ticket ?? Str::random(12)]);
    }
}
