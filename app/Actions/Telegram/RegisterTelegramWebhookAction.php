<?php

declare(strict_types=1);

namespace App\Actions\Telegram;

use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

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

        $webhookUrl = url('/api/webhooks/telegram/'.$integration->webhook_secret);
        if (parse_url($webhookUrl, PHP_URL_SCHEME) !== 'https') {
            return ['success' => false, 'message' => 'Для Telegram нужен публичный HTTPS URL. Настройте адрес приложения и повторите попытку.'];
        }

        try {
            $response = Http::asJson()->connectTimeout(5)->timeout(15)
                ->withOptions(['allow_redirects' => false])
                ->post('https://api.telegram.org/bot'.$integration->bot_token.'/setWebhook', [
                    'url' => $webhookUrl,
                    'secret_token' => $integration->webhook_secret,
                ]);

            if ($response->successful() && $response->json('ok') === true && $response->json('result') === true) {
                return ['success' => true, 'message' => 'Webhook успешно привязан в Telegram.'];
            }
        } catch (ConnectionException) {
            // Exception URLs contain bot credentials; never flash or log their text.
            return ['success' => false, 'message' => 'Не удалось связаться с Telegram. Попробуйте ещё раз.'];
        }

        return ['success' => false, 'message' => 'Telegram не подтвердил привязку webhook. Проверьте токен и доступность HTTPS URL.'];
    }
}
