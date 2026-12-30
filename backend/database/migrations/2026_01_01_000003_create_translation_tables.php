<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source_language', 16)->nullable();
            $table->string('target_language', 16);
            $table->longText('source_text');
            $table->longText('translated_text');
            $table->longText('corrected_text')->nullable();
            $table->json('alternatives')->nullable();
            $table->json('grammar_notes')->nullable();
            $table->json('word_explanations')->nullable();
            $table->string('mode', 24)->default('standard');
            $table->string('provider', 32)->nullable();
            $table->string('model', 64)->nullable();
            $table->string('feature', 32)->default('text_translation');
            $table->unsignedInteger('word_count')->default(0);
            $table->unsignedInteger('character_count')->default(0);
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index(['source_language', 'target_language']);
            $table->index('created_at');
        });

        Schema::create('translation_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('translation_id')->constrained()->cascadeOnDelete();
            $table->string('action', 24)->default('translate');
            $table->timestamp('created_at')->nullable()->useCurrent();

            $table->index(['user_id', 'created_at']);
            $table->index('translation_id');
        });

        Schema::create('favorites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('translation_id')->constrained()->cascadeOnDelete();
            $table->string('note', 500)->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'translation_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('favorites');
        Schema::dropIfExists('translation_history');
        Schema::dropIfExists('translations');
    }
};
