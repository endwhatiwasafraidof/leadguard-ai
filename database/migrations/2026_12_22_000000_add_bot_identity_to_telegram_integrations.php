<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('telegram_integrations', function (Blueprint $table): void {
            $table->unsignedBigInteger('bot_id')->nullable();
            $table->unsignedBigInteger('config_version')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('telegram_integrations', function (Blueprint $table): void {
            $table->dropColumn(['bot_id', 'config_version']);
        });
    }
};
