<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Risk rules. trading_account_id NULL = the user's default rules; a row with
 * an account overrides the default for that account. Uniqueness of the
 * default row is enforced in RiskSetting (MySQL allows multiple NULLs).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('risk_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('trading_account_id')->nullable()->constrained()->cascadeOnDelete();
            $table->decimal('max_risk_per_trade_percent', 5, 2)->default(1.00);
            $table->decimal('max_daily_loss_percent', 5, 2)->default(3.00);
            $table->decimal('max_weekly_loss_percent', 5, 2)->default(6.00);
            $table->decimal('max_drawdown_percent', 5, 2)->default(10.00);
            $table->unsignedSmallInteger('max_open_trades')->default(3);
            $table->unsignedSmallInteger('max_trades_per_day')->default(5);
            $table->decimal('min_risk_reward_ratio', 5, 2)->default(1.50);
            $table->boolean('alerts_enabled')->default(true);
            $table->timestamps();

            $table->unique(['user_id', 'trading_account_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('risk_settings');
    }
};
