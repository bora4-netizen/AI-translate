<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_conversations', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->change();
            $table->string('guest_ip', 45)->nullable()->after('user_id');
            $table->index(['guest_ip', 'last_message_at']);
        });
    }

    public function down(): void
    {
        Schema::table('ai_conversations', function (Blueprint $table) {
            $table->dropIndex(['guest_ip', 'last_message_at']);
            $table->dropColumn('guest_ip');
            $table->foreignId('user_id')->nullable(false)->change();
        });
    }
};
