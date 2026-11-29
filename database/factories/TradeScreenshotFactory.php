<?php

namespace Database\Factories;

use App\Enums\ScreenshotType;
use App\Models\Trade;
use App\Models\TradeScreenshot;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TradeScreenshot> */
class TradeScreenshotFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'trade_id' => fn (array $a) => Trade::factory()->create(['user_id' => $a['user_id']])->id,
            'type' => ScreenshotType::Before,
            'disk' => 'local',
            'path' => fn (array $a) => 'users/'.$a['user_id'].'/screenshots/'.fake()->uuid().'.png',
            'original_name' => 'chart.png',
            'mime_type' => 'image/png',
            'size_bytes' => fake()->numberBetween(20_000, 400_000),
            'caption' => fake()->sentence(4),
        ];
    }
}
