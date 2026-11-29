<?php

namespace Database\Factories;

use App\Models\TradingStrategy;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TradingStrategy> */
class TradingStrategyFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => fake()->unique()->words(3, true),
            'description' => fake()->sentence(),
            'entry_rules' => fake()->sentence(),
            'exit_rules' => fake()->sentence(),
            'timeframe' => fake()->randomElement(['M5', 'M15', 'H1', 'H4']),
            'symbols' => ['EURUSD', 'XAUUSD'],
            'is_active' => true,
        ];
    }
}
