<?php

declare(strict_types=1);

use App\Http\Controllers\PaymentWebhookController;
use App\Http\Controllers\TelegramWebhookController;
use Illuminate\Support\Facades\Route;

Route::post('/webhooks/telegram/{webhookSecret}', TelegramWebhookController::class)->name('webhooks.telegram');
Route::post('/webhooks/yookassa', PaymentWebhookController::class)->name('webhooks.yookassa');
