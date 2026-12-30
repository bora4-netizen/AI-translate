<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('voice_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->uuid('session_uuid')->unique();
            $table->string('mode', 20)->default('single');
            $table->string('source_language', 16)->nullable();
            $table->string('target_language', 16)->nullable();
            $table->string('status', 20)->default('active');
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });

        Schema::create('voice_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('voice_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('direction', 12)->default('input');
            $table->string('speaker_label', 32)->nullable();
            $table->string('input_path')->nullable();
            $table->string('input_mime', 100)->nullable();
            $table->string('output_path')->nullable();
            $table->string('output_mime', 100)->nullable();
            $table->float('duration_seconds')->nullable();
            $table->longText('transcript')->nullable();
            $table->longText('translated_text')->nullable();
            $table->string('source_language', 16)->nullable();
            $table->string('target_language', 16)->nullable();
            $table->string('provider', 32)->nullable();
            $table->string('model', 64)->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index('voice_session_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('voice_records');
        Schema::dropIfExists('voice_sessions');
    }
};
