<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4 manual journal fields.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trades', function (Blueprint $table) {
            $table->foreignId('instrument_id')->nullable()->after('trading_session_id')->constrained()->nullOnDelete();
            $table->string('asset_class', 10)->nullable()->after('symbol');
            $table->decimal('conversion_rate', 20, 10)->nullable()->after('take_profit');
            $table->decimal('r_multiple', 10, 2)->nullable()->after('risk_amount');
            $table->decimal('pips', 16, 2)->nullable()->after('r_multiple');
            $table->text('entry_reason')->nullable()->after('tags');
            $table->text('exit_reason')->nullable()->after('entry_reason');
            $table->text('mistakes')->nullable()->after('exit_reason');
            $table->text('lessons_learned')->nullable()->after('mistakes');
            $table->text('personal_notes')->nullable()->after('lessons_learned');

            $table->index(['user_id', 'asset_class']);
            $table->index(['user_id', 'opened_at']);
        });
    }

    public function down(): void
    {
        Schema::table('trades', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'asset_class']);
            $table->dropIndex(['user_id', 'opened_at']);
            $table->dropConstrainedForeignId('instrument_id');
            $table->dropColumn(['asset_class', 'conversion_rate', 'r_multiple', 'pips', 'entry_reason', 'exit_reason', 'mistakes', 'lessons_learned', 'personal_notes']);
        });
    }
};
