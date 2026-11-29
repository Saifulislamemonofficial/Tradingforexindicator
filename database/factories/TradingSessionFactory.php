<?php

namespace Database\Factories;

use App\Enums\MarketSession;
use App\Models\TradingSession;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TradingSession> */
class TradingSessionFactory extends Factory
{
    public function definition(): array
    {
        $start = fake()->dateTimeBetween('-60 days', '-1 day');

        return [
            'user_id' => User::factory(),
            'session_date' => $start->format('Y-m-d'),
            'market_session' => fake()->randomElement(MarketSession::cases()),
            'started_at' => $start,
            'ended_at' => (clone $start)->modify('+3 hours'),
            'pre_session_plan' => fake()->sentence(),
            'post_session_review' => fake()->sentence(),
            'mood_before' => fake()->numberBetween(1, 5),
            'mood_after' => fake()->numberBetween(1, 5),
            'discipline_rating' => fake()->numberBetween(1, 5),
        ];
    }
}
