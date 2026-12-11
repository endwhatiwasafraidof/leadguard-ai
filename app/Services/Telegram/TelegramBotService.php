<?php

declare(strict_types=1);

namespace App\Services\Telegram;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

final class TelegramBotService
{
    public function sendMessage(#[\SensitiveParameter] string $botToken, string $chatId, string $text): bool
    {
        return ($this->request($botToken, 'sendMessage', ['chat_id' => $chatId, 'text' => mb_substr($text, 0, 4096)])['ok'] ?? false) === true;
    }

    /** @return array<string, mixed> */
    public function setWebhook(#[\SensitiveParameter] string $botToken, string $webhookUrl): array
    {
        $secret = basename((string) parse_url($webhookUrl, PHP_URL_PATH));

        return $this->request($botToken, 'setWebhook', ['url' => $webhookUrl, 'secret_token' => $secret]);
    }

    /** @param array<string, string> $data
     * @return array<string, mixed>
     */
    private function request(#[\SensitiveParameter] string $token, string $method, array $data): array
    {
        try {
            $response = Http::asJson()->connectTimeout(5)->timeout(10)->withOptions(['allow_redirects' => false])
                ->post('https://api.telegram.org/bot'.$token.'/'.$method, $data);
            $body = $response->json();
            if ($response->successful() && is_array($body) && ($body['ok'] ?? false) === true) {
                return $body;
            }
            Log::warning('Telegram API request failed.', ['method' => $method, 'status' => $response->status()]);
        } catch (ConnectionException) {
            Log::warning('Telegram API connection failed.', ['method' => $method]);

            return ['ok' => false, 'connection_error' => true];
        }

        return ['ok' => false];
    }
}
