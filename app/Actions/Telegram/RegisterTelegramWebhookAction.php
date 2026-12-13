<?php

declare(strict_types=1);

namespace App\Actions\Telegram;

use App\Models\User;
use App\Services\Telegram\TelegramBotService;

final class RegisterTelegramWebhookAction
{
    /** @return array{success: bool, message: string} */
    public function execute(User $user): array
    {
        $integration = app(GetTelegramIntegrationAction::class)->execute($user);
        if ($integration === null || empty($integration->getRawOriginal('bot_token'))) {
            return ['success' => false, 'message' => 'Сначала сохраните токен Telegram-бота.'];
        }
        if (! $integration->is_active) {
            return ['success' => false, 'message' => 'Включите интеграцию перед привязкой webhook.'];
        }

        $secret = $integration->webhook_header_secret;
        if (! is_string($secret) || $secret === '') {
            return ['success' => false, 'message' => 'Сохраните настройки Telegram-бота, затем повторите привязку webhook.'];
        }

        $webhookUrl = $integration->webhookUrl();
        if (parse_url($webhookUrl, PHP_URL_SCHEME) !== 'https') {
            return ['success' => false, 'message' => 'Для Telegram нужен публичный HTTPS URL. Настройте адрес приложения и повторите попытку.'];
        }

        $response = app(TelegramBotService::class)->setWebhook($integration->bot_token, $webhookUrl, $secret);
        if (($response['ok'] ?? false) === true && ($response['result'] ?? false) === true) {
            return ['success' => true, 'message' => 'Webhook успешно привязан в Telegram.'];
        }
        if ($response['connection_error'] ?? false) {
            // Exception URLs contain bot credentials; never flash or log their text.
            return ['success' => false, 'message' => 'Не удалось связаться с Telegram. Попробуйте ещё раз.'];
        }

        return ['success' => false, 'message' => 'Telegram не подтвердил привязку webhook. Проверьте токен и доступность HTTPS URL.'];
    }
}
