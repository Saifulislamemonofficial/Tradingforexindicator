<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * OHLC candles for market analysis, per user. Filled by the user's own MT5
 * bridge / EA (closed bars only) or by a CSV upload. Times are UTC bar open
 * times. One row per (user, symbol, timeframe, bar).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('market_candles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('trading_account_id')->nullable()->constrained()->nullOnDelete();
            $table->string('symbol', 30);
            $table->string('timeframe', 3);
            $table->timestamp('opened_at');
            $table->decimal('open', 20, 8);
            $table->decimal('high', 20, 8);
            $table->decimal('low', 20, 8);
            $table->decimal('close', 20, 8);
            $table->unsignedBigInteger('tick_volume')->default(0);
            $table->string('source', 12);
            $table->timestamps();

            $table->unique(['user_id', 'symbol', 'timeframe', 'opened_at'], 'market_candles_series_bar_unique');
        });

        // Symbols/timeframes the user asks this account's bridge to send.
        Schema::table('trading_accounts', function (Blueprint $table) {
            $table->json('market_watchlist')->nullable()->after('bridge_type');
        });
    }

    public function down(): void
    {
        Schema::table('trading_accounts', function (Blueprint $table) {
            $table->dropColumn('market_watchlist');
        });
        Schema::dropIfExists('market_candles');
    }
};
