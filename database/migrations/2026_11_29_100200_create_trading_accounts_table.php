<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A broker account owned by one user. Never stores a broker trading
 * password: the MT5 bridge authenticates with a hashed, revocable sync token.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trading_accounts', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('broker_id')->constrained()->restrictOnDelete();
            $table->string('name', 100);
            $table->string('account_number', 50);
            $table->string('server', 100)->default(''); // not nullable so the owner unique index also covers it
            $table->string('platform', 10)->default('mt5');
            $table->string('connector', 20)->default('mt5');
            $table->string('account_type', 10)->default('live');
            $table->char('currency', 3)->default('USD');
            $table->unsignedInteger('leverage')->nullable();
            $table->decimal('initial_balance', 20, 2)->default(0);
            $table->decimal('current_balance', 20, 2)->default(0);
            $table->decimal('current_equity', 20, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->string('sync_token_hash', 64)->nullable()->unique();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['user_id', 'broker_id', 'account_number', 'server'], 'trading_accounts_owner_unique');
            $table->index(['user_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trading_accounts');
    }
};
