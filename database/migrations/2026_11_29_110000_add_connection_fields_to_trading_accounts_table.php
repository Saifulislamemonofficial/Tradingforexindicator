<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3: connection lifecycle for broker accounts, preparing for the MT5
 * bridge sync (Phase 5). Still no password column of any kind.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trading_accounts', function (Blueprint $table) {
            $table->string('connection_status', 20)->default('manual')->after('connector');
            $table->string('bridge_type', 20)->nullable()->after('connection_status');
            $table->timestamp('sync_token_issued_at')->nullable()->after('sync_token_hash');
            $table->timestamp('connected_at')->nullable()->after('last_synced_at');
            $table->timestamp('disconnected_at')->nullable()->after('connected_at');
            $table->string('last_sync_error', 500)->nullable()->after('disconnected_at');
            $table->index(['user_id', 'connection_status']);
        });
    }

    public function down(): void
    {
        Schema::table('trading_accounts', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'connection_status']);
            $table->dropColumn(['connection_status', 'bridge_type', 'sync_token_issued_at', 'connected_at', 'disconnected_at', 'last_sync_error']);
        });
    }
};
