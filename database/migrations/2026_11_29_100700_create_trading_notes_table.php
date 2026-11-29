<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Journal notes: standalone, or attached to a trade and/or a trading session.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trading_notes', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('trade_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('trading_session_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20)->default('general');
            $table->string('title', 150);
            $table->text('body');
            $table->boolean('is_pinned')->default(false);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'type']);
            $table->index(['user_id', 'is_pinned']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trading_notes');
    }
};
