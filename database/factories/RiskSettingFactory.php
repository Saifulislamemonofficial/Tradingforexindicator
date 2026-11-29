<?php

namespace Database\Factories;

use App\Models\RiskSetting;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<RiskSetting> */
class RiskSettingFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'max_risk_per_trade_percent' => '1.00',
            'max_daily_loss_percent' => '3.00',
            'max_weekly_loss_percent' => '6.00',
            'max_drawdown_percent' => '10.00',
            'max_open_trades' => 3,
            'max_trades_per_day' => 5,
            'min_risk_reward_ratio' => '1.50',
            'alerts_enabled' => true,
        ];
    }
}
