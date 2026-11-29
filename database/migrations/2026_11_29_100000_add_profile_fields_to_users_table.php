<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('timezone', 64)->default('UTC')->after('password');
            $table->char('base_currency', 3)->default('USD')->after('timezone');
            $table->string('theme', 10)->default('system')->after('base_currency');
            $table->boolean('is_admin')->default(false)->after('theme');
            $table->timestamp('last_login_at')->nullable()->after('remember_token');
            $table->string('last_login_ip', 45)->nullable()->after('last_login_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['timezone', 'base_currency', 'theme', 'is_admin', 'last_login_at', 'last_login_ip']);
        });
    }
};
