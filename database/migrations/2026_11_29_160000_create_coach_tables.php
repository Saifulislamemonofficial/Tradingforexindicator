<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * AI trading coach: one report per user, period and account currency, and a
 * log of every AI provider call (used for the monthly plan limit).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coach_reports', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('period_type', 10);           // weekly | monthly
            $table->date('period_start');                // first day, user's timezone
            $table->date('period_end');                  // last day, inclusive
            $table->char('currency', 3);
            $table->string('status', 12)->default('pending'); // pending | processing | ready | failed
            $table->json('facts')->nullable();           // computed from the user's trades
            $table->json('insights')->nullable();        // rule-based findings from the facts
            $table->json('ai_output')->nullable();       // AI narrative (validated)
            $table->string('ai_status', 24)->default('none');
            $table->string('provider', 30)->nullable();
            $table->string('model', 80)->nullable();
            $table->unsignedInteger('input_tokens')->nullable();
            $table->unsignedInteger('output_tokens')->nullable();
            $table->string('error', 500)->nullable();
            $table->timestamp('generated_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'period_type', 'period_start', 'currency'], 'coach_reports_period_unique');
            $table->index(['user_id', 'status']);
        });

        Schema::create('ai_usage', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('coach_report_id')->nullable()->constrained()->nullOnDelete();
            $table->string('feature', 30)->default('coach_report');
            $table->string('provider', 30);
            $table->string('model', 80)->nullable();
            $table->string('status', 12)->default('pending'); // pending | success | failed | rejected
            $table->unsignedInteger('input_tokens')->nullable();
            $table->unsignedInteger('output_tokens')->nullable();
            $table->string('error', 500)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_usage');
        Schema::dropIfExists('coach_reports');
    }
};
