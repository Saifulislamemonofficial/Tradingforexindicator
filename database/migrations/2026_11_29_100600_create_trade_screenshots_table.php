<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Chart screenshots. Files live on a private disk under users/{id}/ and are
 * served only through authorised routes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trade_screenshots', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('trade_id')->constrained()->cascadeOnDelete();
            $table->string('type', 10)->default('before');
            $table->string('disk', 30)->default('local');
            $table->string('path');
            $table->string('original_name')->nullable();
            $table->string('mime_type', 50);
            $table->unsignedInteger('size_bytes');
            $table->string('caption')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'trade_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trade_screenshots');
    }
};
