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
            $table->text('webhook_header_secret')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('telegram_integrations', function (Blueprint $table): void {
            $table->dropColumn('webhook_header_secret');
        });
    }
};
