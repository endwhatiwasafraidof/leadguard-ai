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
    public function verifiedBotId(#[\SensitiveParameter] string $token): ?int
    {
        if (! preg_match('/\A[0-9]+:[A-Za-z0-9_-]+\z/', $token)) {
            return null;
        }

        try {
            $response = Http::connectTimeout(5)->timeout(10)->withoutRedirecting()
                ->get('https://api.telegram.org/bot'.$token.'/getMe');
            $body = $response->json();
        } catch (ConnectionException|RequestException|TransferException) {
            // Transport errors may contain the authenticated URL and response fragments.
            return null;
        }

        $bot = $body['result'] ?? null;
        $id = $bot['id'] ?? null;
        if (! $response->ok() || ($body['ok'] ?? null) !== true || ($bot['is_bot'] ?? null) !== true
            || ! is_int($id) || $id < 1 || $id > 4_503_599_627_370_495
            || ! is_string($bot['first_name'] ?? null) || trim($bot['first_name']) === '') {
            return null;
        }

        return $id;
    }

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
