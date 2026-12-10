<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('workspace_id')
                ->nullable()
                ->after('id')
                ->constrained('workspaces')
                ->cascadeOnDelete();
            $table->string('role', 32)->default('owner')->after('email');
            $table->string('telegram_chat_id', 64)->nullable()->after('role');

            $table->index(['workspace_id', 'role']);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['workspace_id']);
            $table->dropIndex(['workspace_id', 'role']);
            $table->dropColumn(['workspace_id', 'role', 'telegram_chat_id']);
        });
    }
};