<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A trader's working session (one sitting at the charts): plan, review and
 * mindset. Not to be confused with HTTP sessions (`sessions` table).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trading_sessions', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('trading_account_id')->nullable()->constrained()->nullOnDelete();
            $table->date('session_date');
            $table->string('market_session', 30)->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->text('pre_session_plan')->nullable();
            $table->text('post_session_review')->nullable();
            $table->unsignedTinyInteger('mood_before')->nullable();
            $table->unsignedTinyInteger('mood_after')->nullable();
            $table->unsignedTinyInteger('discipline_rating')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'session_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trading_sessions');
    }
};
