<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 9: configurable plans, offline payment requests (verified by an
 * admin), billing history (invoices), platform settings and user suspension.
 *
 * The third tier is renamed from "elite" to "premium".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 20)->unique();
            $table->string('name', 50);
            $table->string('description', 255)->nullable();
            $table->decimal('price_monthly', 10, 2)->default(0);
            $table->decimal('price_yearly', 10, 2)->default(0);
            $table->char('currency', 3)->default('USD');
            $table->json('limits');
            $table->json('features')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->foreignId('granted_by')->nullable()->after('canceled_at')->constrained('users')->nullOnDelete();
            $table->string('notes', 255)->nullable()->after('granted_by');
            $table->index(['status', 'plan']);
        });

        DB::table('subscriptions')->where('plan', 'elite')->update(['plan' => 'premium']);

        // Default plan rows; admins edit them afterwards in /admin/plans.
        $order = 0;
        foreach (config('tradepilot.plans') as $slug => $plan) {
            DB::table('plans')->insert([
                'slug' => $slug,
                'name' => $plan['name'],
                'description' => $plan['description'] ?? null,
                'price_monthly' => $plan['price']['monthly'],
                'price_yearly' => $plan['price']['yearly'],
                'currency' => 'USD',
                'limits' => json_encode($plan['limits']),
                'features' => json_encode($plan['features'] ?? []),
                'is_active' => true,
                'sort_order' => $order++,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained()->nullOnDelete();
            $table->string('number', 40)->unique();
            $table->string('provider', 30);
            $table->string('provider_invoice_id')->nullable();
            $table->string('status', 20);
            $table->string('plan', 20)->nullable();
            $table->string('billing_cycle', 10)->nullable();
            $table->decimal('subtotal', 10, 2)->default(0);
            $table->decimal('tax', 10, 2)->default(0);
            $table->decimal('total', 10, 2)->default(0);
            $table->char('currency', 3)->default('USD');
            $table->string('description', 255)->nullable();
            $table->timestamp('period_start')->nullable();
            $table->timestamp('period_end')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'provider_invoice_id']);
            $table->index(['user_id', 'created_at']);
            $table->index(['status', 'paid_at']);
        });

        Schema::create('payment_requests', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('plan', 20);
            $table->string('billing_cycle', 10);
            $table->decimal('amount', 10, 2);
            $table->char('currency', 3);
            $table->string('method', 30);
            $table->string('reference', 100);
            $table->string('sender', 100)->nullable();
            $table->date('paid_on');
            $table->string('proof_path')->nullable();
            $table->string('note', 500)->nullable();
            $table->string('status', 20)->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('admin_note', 500)->nullable();
            $table->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->index(['method', 'reference']);
            $table->index(['status', 'created_at']);
            $table->index(['user_id', 'created_at']);
        });

        Schema::create('platform_settings', function (Blueprint $table) {
            $table->string('key', 60)->primary();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('suspended_at')->nullable()->after('is_admin');
            $table->string('suspension_reason', 255)->nullable()->after('suspended_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['suspended_at', 'suspension_reason']));
        Schema::dropIfExists('platform_settings');
        Schema::dropIfExists('payment_requests');
        Schema::dropIfExists('invoices');
        DB::table('subscriptions')->where('plan', 'premium')->update(['plan' => 'elite']);
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropIndex(['status', 'plan']);
            $table->dropConstrainedForeignId('granted_by');
            $table->dropColumn('notes');
        });
        Schema::dropIfExists('plans');
    }
};
