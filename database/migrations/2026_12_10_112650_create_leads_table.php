<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('telegram_integration_id')
                ->nullable()
                ->constrained('telegram_integrations')
                ->nullOnDelete();
            $table->string('external_chat_id', 64);
            $table->string('telegram_username')->nullable();
            $table->string('client_name')->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('email')->nullable();
            $table->unsignedTinyInteger('score')->default(0);
            $table->string('temperature', 16)->default('cold'); // hot, warm, cold, spam
            $table->string('status', 24)->default('new'); // new, qualifying, qualified, handoff, closed
            $table->text('ai_summary')->nullable();
            $table->json('extracted_data')->nullable();
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();

            $table->unique(['workspace_id', 'external_chat_id']);
            $table->index(['workspace_id', 'status', 'temperature']);
            $table->index(['workspace_id', 'last_message_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leads');
    }
};