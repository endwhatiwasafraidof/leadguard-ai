<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manager_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->foreignId('message_id')->unique()->constrained()->cascadeOnDelete();
            // Retain the original destination even if the integration is removed.
            $table->unsignedBigInteger('telegram_integration_id');
            $table->string('chat_id', 64);
            $table->text('card');
            $table->string('status', 16)->default('pending');
            $table->timestamp('available_at')->nullable();
            $table->unsignedBigInteger('current_attempt_id')->nullable();
            $table->timestamp('lease_expires_at')->nullable();
            $table->string('error_code', 64)->nullable();
            $table->timestamps();
            $table->index(['workspace_id', 'lead_id', 'status']);
            $table->index(['status', 'available_at']);
            $table->index(['status', 'lease_expires_at']);
        });

        Schema::create('manager_delivery_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('manager_delivery_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('number');
            $table->string('status', 16);
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->string('error_code', 64)->nullable();
            $table->string('telegram_chat_id', 64)->nullable();
            $table->unsignedBigInteger('telegram_message_id')->nullable();
            $table->unique(['manager_delivery_id', 'number']);
            $table->index(['workspace_id', 'manager_delivery_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('manager_delivery_attempts');
        Schema::dropIfExists('manager_deliveries');
    }
};
