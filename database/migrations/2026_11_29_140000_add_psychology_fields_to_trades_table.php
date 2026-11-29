<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 7 psychology journal. `emotion` (Phase 1) is the state before entry;
 * these add the state after exit, a 1–10 confidence score, plan adherence
 * and structured mistake tags (the free-text `mistakes` stays).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trades', function (Blueprint $table) {
            $table->string('emotion_after', 30)->nullable()->after('emotion');
            $table->unsignedTinyInteger('confidence')->nullable()->after('emotion_after');
            $table->boolean('followed_plan')->nullable()->after('confidence');
            $table->json('mistake_tags')->nullable()->after('mistakes');
        });

        Schema::table('trading_strategies', function (Blueprint $table) {
            $table->text('risk_rules')->nullable()->after('exit_rules');
        });
    }

    public function down(): void
    {
        Schema::table('trades', function (Blueprint $table) {
            $table->dropColumn(['emotion_after', 'confidence', 'followed_plan', 'mistake_tags']);
        });

        Schema::table('trading_strategies', function (Blueprint $table) {
            $table->dropColumn('risk_rules');
        });
    }
};
