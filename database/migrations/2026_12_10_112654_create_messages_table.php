<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->string('direction', 16); // incoming, outgoing
            $table->string('sender_type', 16); // client, ai, manager
            $table->text('content');
            $table->string('telegram_message_id', 64)->nullable();
            $table->json('ai_metadata')->nullable();
            $table->timestamps();

            $table->index(['lead_id', 'created_at']);
            $table->index(['workspace_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
    }
};