<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Leads\QualifyLeadAction;
use App\Models\TelegramIntegration;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class ProcessTelegramUpdateJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    /** @param array<string, mixed> $payload */
    public function __construct(public int $integrationId, public array $payload)
    {
        $this->onConnection(config('services.telegram.queue_connection') ?? config('queue.default'));
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [10, 30];
    }

    public function handle(QualifyLeadAction $action): void
    {
        $integration = TelegramIntegration::withoutGlobalScope('workspace')->whereKey($this->integrationId)->where('is_active', true)->first();
        if ($integration === null) {
            return;
        }
        $integration->update(['last_webhook_at' => now()]);
        $message = $this->payload['message'] ?? null;
        if (! is_array($message) || ! is_string($message['text'] ?? null) || trim($message['text']) === '') {
            return;
        }
        $chat = $message['chat'] ?? null;
        $from = $message['from'] ?? null;
        if (! is_array($chat) || ! is_array($from) || ($from['is_bot'] ?? false) === true) {
            return;
        }
        $chatId = $chat['id'] ?? null;
        $messageId = $message['message_id'] ?? null;
        if ((! is_int($chatId) && ! is_string($chatId)) || (! is_int($messageId) && ! is_string($messageId))) {
            return;
        }
        $name = trim(implode(' ', array_filter([
            is_string($from['first_name'] ?? null) ? $from['first_name'] : '',
            is_string($from['last_name'] ?? null) ? $from['last_name'] : '',
        ])));
        $action->execute($integration, [
            'external_chat_id' => (string) $chatId,
            'telegram_username' => is_string($from['username'] ?? null) ? mb_substr($from['username'], 0, 255) : null,
            'client_name' => $name !== '' ? mb_substr($name, 0, 255) : null,
        ], $message['text'], (string) $messageId);
    }
}
