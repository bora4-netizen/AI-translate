<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->default('user')->after('password');
            $table->boolean('is_active')->default(true)->after('role');
            $table->unsignedInteger('daily_quota')->nullable()->after('is_active');
            $table->string('avatar_url', 500)->nullable()->after('daily_quota');
            $table->timestamp('last_login_at')->nullable()->after('avatar_url');
            $table->index(['role', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['role', 'is_active']);
            $table->dropColumn(['role', 'is_active', 'daily_quota', 'avatar_url', 'last_login_at']);
        });
    }
};
