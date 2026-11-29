<?php

namespace Database\Factories;

use App\Enums\AccountType;
use App\Enums\ConnectorType;
use App\Enums\Platform;
use App\Models\Broker;
use App\Models\TradingAccount;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TradingAccount> */
class TradingAccountFactory extends Factory
{
    public function definition(): array
    {
        $balance = fake()->randomElement(['1000.00', '2500.00', '5000.00', '10000.00']);

        return [
            'user_id' => User::factory(),
            'broker_id' => Broker::factory(),
            'name' => fake()->randomElement(['Main', 'Swing', 'Scalping', 'Prop challenge']).' account',
            'account_number' => (string) fake()->unique()->numberBetween(10_000_000, 99_999_999),
            'server' => 'MT5-Real'.fake()->numberBetween(1, 30),
            'platform' => Platform::Mt5,
            'connector' => ConnectorType::Mt5,
            'account_type' => AccountType::Live,
            'currency' => 'USD',
            'leverage' => fake()->randomElement([100, 200, 500, 1000]),
            'initial_balance' => $balance,
            'current_balance' => $balance,
            'current_equity' => $balance,
            'is_active' => true,
        ];
    }

    public function demo(): static
    {
        return $this->state(['account_type' => AccountType::Demo, 'server' => 'MT5-Demo']);
    }
}
