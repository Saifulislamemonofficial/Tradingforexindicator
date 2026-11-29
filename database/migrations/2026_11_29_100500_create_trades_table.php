<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Closed or open positions. Money uses DECIMAL(20,2) in account currency;
 * prices and volumes use DECIMAL(20,8)/(16,4). Duplicate prevention on sync:
 * a broker ticket is unique per trading account.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trades', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('trading_account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('trading_strategy_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('trading_session_id')->nullable()->constrained()->nullOnDelete();

            $table->string('broker_ticket', 64);
            $table->string('position_id', 64)->nullable();
            $table->string('symbol', 30);
            $table->string('direction', 4);
            $table->string('status', 10)->default('closed');
            $table->string('source', 20)->default('manual');

            $table->decimal('volume', 16, 4);
            $table->decimal('open_price', 20, 8);
            $table->decimal('close_price', 20, 8)->nullable();
            $table->decimal('stop_loss', 20, 8)->nullable();
            $table->decimal('take_profit', 20, 8)->nullable();
            $table->timestamp('opened_at');
            $table->timestamp('closed_at')->nullable();

            $table->decimal('commission', 20, 2)->default(0);
            $table->decimal('swap', 20, 2)->default(0);
            $table->decimal('profit', 20, 2)->default(0);
            $table->decimal('net_profit', 20, 2)->default(0);
            $table->decimal('risk_amount', 20, 2)->nullable();

            $table->unsignedTinyInteger('rating')->nullable();
            $table->string('emotion', 30)->nullable();
            $table->json('tags')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['trading_account_id', 'broker_ticket'], 'trades_account_ticket_unique');
            $table->index(['user_id', 'closed_at']);
            $table->index(['user_id', 'symbol']);
            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trades');
    }
};
