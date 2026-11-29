<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes for queries added late in the project:
 *  - users.created_at: sign-ups per month (admin analytics) and newest-first user lists.
 *  - subscriptions (status, current_period_end): hourly renewal reminders and expiry runs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->index('created_at');
        });
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->index(['status', 'current_period_end']);
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropIndex(['status', 'current_period_end']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['created_at']);
        });
    }
};
