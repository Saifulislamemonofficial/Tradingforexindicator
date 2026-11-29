<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 12: coupons, referrals and affiliate commissions, support tickets,
 * feedback and feature requests, and an email log for de-duplicated
 * notifications (renewal reminders).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();            // stored upper case
            $table->string('description')->nullable();
            $table->string('type', 10);                      // percent | fixed
            $table->decimal('value', 10, 2);
            $table->char('currency', 3)->nullable();         // fixed coupons only
            $table->json('plans')->nullable();               // null = every paid plan
            $table->json('billing_cycles')->nullable();      // null = monthly and yearly
            $table->unsignedInteger('max_redemptions')->nullable();
            $table->unsignedInteger('max_per_user')->default(1);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('coupon_redemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coupon_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payment_request_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('discount', 10, 2);
            $table->char('currency', 3);
            $table->string('status', 10)->default('reserved'); // reserved | redeemed | released
            $table->timestamps();
            $table->index(['coupon_id', 'status']);
        });

        Schema::table('payment_requests', function (Blueprint $table) {
            $table->decimal('list_price', 10, 2)->nullable()->after('amount');
            $table->decimal('discount', 10, 2)->default(0)->after('list_price');
            $table->foreignId('coupon_id')->nullable()->after('discount')->constrained()->nullOnDelete();
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->decimal('discount', 10, 2)->default(0)->after('subtotal');
            $table->string('coupon_code', 40)->nullable()->after('discount');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('referral_code', 16)->nullable()->unique();
            $table->foreignId('referred_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('referred_at')->nullable();
            $table->boolean('product_emails')->default(true); // renewal reminders and product news
        });

        Schema::create('referral_commissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();          // the referrer (earns)
            $table->foreignId('referred_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('invoice_id')->unique()->constrained()->cascadeOnDelete(); // one commission per paid invoice
            $table->decimal('invoice_total', 10, 2);
            $table->decimal('rate', 5, 2);                                           // percent
            $table->decimal('amount', 10, 2);
            $table->char('currency', 3);
            $table->string('status', 10)->default('pending');                        // pending | approved | paid | void
            $table->timestamp('available_at');                                       // end of the hold period
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->string('payout_reference', 100)->nullable();
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status']);
        });

        Schema::create('support_tickets', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('subject', 150);
            $table->string('category', 20);   // billing | sync | account | bug | other
            $table->string('priority', 10)->default('normal'); // low | normal | high
            $table->string('status', 20)->default('open');     // open | answered | closed
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_reply_at')->nullable();
            $table->timestamp('first_response_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'last_reply_at']);
        });

        Schema::create('support_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('support_ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_staff')->default(false);
            $table->text('body');
            $table->timestamps();
        });

        Schema::create('feedback_items', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);                       // feature | improvement | bug
            $table->string('title', 150);
            $table->text('body');
            $table->string('status', 20)->default('open');    // open | planned | in_progress | done | declined
            $table->text('admin_response')->nullable();
            $table->unsignedInteger('votes_count')->default(0);
            $table->timestamps();
            $table->index(['status', 'votes_count']);
        });

        Schema::create('feedback_votes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('feedback_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['feedback_item_id', 'user_id']);
        });

        Schema::create('email_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 50);
            $table->string('dedupe_key', 120);
            $table->timestamp('sent_at');
            $table->unique(['type', 'dedupe_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_log');
        Schema::dropIfExists('feedback_votes');
        Schema::dropIfExists('feedback_items');
        Schema::dropIfExists('support_messages');
        Schema::dropIfExists('support_tickets');
        Schema::dropIfExists('referral_commissions');
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('referred_by');
            $table->dropUnique(['referral_code']);
            $table->dropColumn(['referral_code', 'referred_at', 'product_emails']);
        });
        Schema::table('invoices', fn (Blueprint $table) => $table->dropColumn(['discount', 'coupon_code']));
        Schema::table('payment_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('coupon_id');
            $table->dropColumn(['list_price', 'discount']);
        });
        Schema::dropIfExists('coupon_redemptions');
        Schema::dropIfExists('coupons');
    }
};
