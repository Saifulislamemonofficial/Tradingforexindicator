<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5: read-only broker sync. Raw broker data (MT5 deals, CSV rows) is
 * stored exactly as received, separate from the normalised `trades` table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('broker_sync_runs', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('trading_account_id')->constrained()->cascadeOnDelete();
            $table->string('source', 20);   // mt5_bridge | csv
            $table->string('trigger', 20)->default('auto'); // auto | manual | import
            $table->string('status', 20)->default('running'); // running | success | partial | failed
            $table->unsignedInteger('received')->default(0);
            $table->unsignedInteger('created')->default(0);
            $table->unsignedInteger('updated')->default(0);
            $table->unsignedInteger('skipped')->default(0);
            $table->json('warnings')->nullable();
            $table->string('message', 500)->nullable();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['trading_account_id', 'started_at']);
            $table->index(['user_id', 'status']);
        });

        Schema::create('broker_raw_deals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('trading_account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('broker_sync_run_id')->nullable()->constrained()->nullOnDelete();
            $table->string('deal_ticket', 64);
            $table->string('order_ticket', 64)->nullable();
            $table->string('position_id', 64)->nullable();
            $table->string('symbol', 50)->default('');
            $table->string('type', 20);   // buy | sell | balance | credit | charge | correction | bonus | commission | other
            $table->string('entry', 10);  // in | out | inout | out_by | none
            $table->decimal('volume', 16, 4)->default(0);
            $table->decimal('price', 20, 8)->default(0);
            $table->decimal('profit', 20, 2)->default(0);
            $table->decimal('commission', 20, 2)->default(0);
            $table->decimal('swap', 20, 2)->default(0);
            $table->decimal('fee', 20, 2)->default(0);
            $table->decimal('stop_loss', 20, 8)->nullable();
            $table->decimal('take_profit', 20, 8)->nullable();
            $table->string('magic', 32)->nullable();
            $table->string('comment', 100)->nullable();
            $table->timestamp('executed_at');
            $table->json('payload');
            $table->timestamps();

            // Duplicate prevention: one row per broker deal ticket per account.
            $table->unique(['trading_account_id', 'deal_ticket'], 'raw_deals_account_ticket_unique');
            $table->index(['trading_account_id', 'position_id']);
            $table->index(['trading_account_id', 'executed_at']);
        });

        Schema::create('broker_import_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('trading_account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('broker_sync_run_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('row_number');
            $table->string('external_id', 64)->nullable();
            $table->string('status', 20); // imported | updated | duplicate | invalid | skipped
            $table->string('error', 255)->nullable();
            $table->json('payload');
            $table->timestamps();

            $table->index(['trading_account_id', 'external_id']);
        });

        Schema::table('trading_accounts', function (Blueprint $table) {
            $table->timestamp('sync_requested_at')->nullable()->after('last_synced_at');
            $table->timestamp('last_heartbeat_at')->nullable()->after('sync_requested_at');
            $table->string('bridge_version', 30)->nullable()->after('bridge_type');
        });

        Schema::table('trades', function (Blueprint $table) {
            $table->decimal('closed_volume', 16, 4)->nullable()->after('volume');
            $table->index(['trading_account_id', 'position_id']);
        });
    }

    public function down(): void
    {
        Schema::table('trades', function (Blueprint $table) {
            $table->dropIndex(['trading_account_id', 'position_id']);
            $table->dropColumn('closed_volume');
        });
        Schema::table('trading_accounts', function (Blueprint $table) {
            $table->dropColumn(['sync_requested_at', 'last_heartbeat_at', 'bridge_version']);
        });
        Schema::dropIfExists('broker_import_rows');
        Schema::dropIfExists('broker_raw_deals');
        Schema::dropIfExists('broker_sync_runs');
    }
};
