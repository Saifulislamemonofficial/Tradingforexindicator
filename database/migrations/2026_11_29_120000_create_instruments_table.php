<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Instrument specifications used by the P&L calculator.
 * user_id NULL = global default (admin managed); a row with user_id is that
 * user's override (brokers differ, e.g. index contract sizes).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('instruments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('symbol', 30);
            $table->string('name', 100);
            $table->string('asset_class', 10);
            $table->char('base_currency', 4)->nullable();
            $table->char('quote_currency', 4);
            $table->decimal('contract_size', 20, 4);
            $table->decimal('pip_size', 20, 10);
            $table->unsignedTinyInteger('price_digits');
            $table->decimal('min_lot', 12, 4)->default(0.01);
            $table->decimal('lot_step', 12, 4)->default(0.01);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['user_id', 'symbol']);
            $table->index(['symbol', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('instruments');
    }
};
