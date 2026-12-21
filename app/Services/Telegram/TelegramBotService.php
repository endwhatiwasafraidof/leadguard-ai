<?php

declare(strict_types=1);

namespace App\Services\Telegram;

use App\DTOs\ManagerSendResult;
use GuzzleHttp\Exception\TransferException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

final class TelegramBotService
{
    public function sendManagerCard(#[\SensitiveParameter] string $botToken, string $chatId, #[\SensitiveParameter] string $text): ManagerSendResult
    {
        try {
            $response = Http::asJson()->connectTimeout(5)->timeout(10)->withoutRedirecting()
                ->post('https://api.telegram.org/bot'.$botToken.'/sendMessage', [
                    'chat_id' => $chatId, 'text' => mb_substr($text, 0, 4096),
                ]);
            $body = $response->json();
        } catch (ConnectionException|RequestException|TransferException) {
            return ManagerSendResult::unknown('transport');
        }

        $status = $response->status();
        if ($status >= 500) {
            return ManagerSendResult::unknown('http_5xx');
        }
        $messageId = $body['result']['message_id'] ?? null;
        $recipient = $body['result']['chat']['id'] ?? null;
        if ($status === 200 && ($body['ok'] ?? null) === true
            && is_int($messageId) && $messageId > 0 && is_int($recipient) && (string) $recipient === $chatId) {
            return ManagerSendResult::accepted($chatId, $messageId);
        }
        if (($body['ok'] ?? null) === false && ($body['error_code'] ?? null) === $status) {
            if ($status === 429) {
                $delay = $body['parameters']['retry_after'] ?? null;

                return ManagerSendResult::refused('telegram_429', is_int($delay) && $delay > 0 ? $delay : 10);
            }
            if (in_array($status, [400, 401, 403, 404], true)) {
                return ManagerSendResult::refused('telegram_'.$status);
            }
        }

        return ManagerSendResult::unknown('unverified_response');
    }

    public function sendMessage(#[\SensitiveParameter] string $botToken, string $chatId, string $text): bool
    {
        return ($this->request($botToken, 'sendMessage', ['chat_id' => $chatId, 'text' => mb_substr($text, 0, 4096)])['ok'] ?? false) === true;
    }

    /** @return array<string, mixed> */
    public function setWebhook(#[\SensitiveParameter] string $botToken, string $webhookUrl, #[\SensitiveParameter] string $headerSecret): array
    {
        return $this->request($botToken, 'setWebhook', ['url' => $webhookUrl, 'secret_token' => $headerSecret]);
    }

    /** @param array<string, string> $data
     * @return array<string, mixed>
     */
    private function request(#[\SensitiveParameter] string $token, string $method, #[\SensitiveParameter] array $data): array
    {
        try {
            $response = Http::asJson()->connectTimeout(5)->timeout(10)->withOptions(['allow_redirects' => false])
                ->post('https://api.telegram.org/bot'.$token.'/'.$method, $data);
            $body = $response->json();
            if ($response->successful() && is_array($body) && ($body['ok'] ?? false) === true) {
                return $body;
            }
            Log::warning('Telegram API request failed.', ['method' => $method, 'status' => $response->status()]);
        } catch (ConnectionException|RequestException|TransferException) {
            Log::warning('Telegram API connection failed.', ['method' => $method]);

            return ['ok' => false, 'connection_error' => true];
        }

        return ['ok' => false];
    }
}
