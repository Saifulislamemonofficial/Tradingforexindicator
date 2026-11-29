<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Global broker catalogue (not tenant data). Capabilities mirror
 * config/tradepilot.php: MT5 and CSV are generic; the Exness proprietary API
 * is a separate optional capability. No broker gets an invented API.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('brokers', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 50)->unique();
            $table->string('name', 100);
            $table->string('website')->nullable();
            $table->boolean('supports_mt5')->default(true);
            $table->boolean('supports_proprietary_api')->default(false);
            $table->boolean('supports_csv')->default(true);
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('brokers');
    }
};
