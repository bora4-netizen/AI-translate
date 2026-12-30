<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('preferred_source_language', 16)->default('auto');
            $table->string('preferred_target_language', 16)->default('en');
            $table->string('theme', 12)->default('system');
            $table->string('formality_mode', 20)->default('standard');
            $table->boolean('auto_speak')->default(false);
            $table->boolean('save_history')->default(true);
            $table->string('default_voice', 32)->default('alloy');
            $table->json('extra')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_settings');
    }
};
