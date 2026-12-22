<?php

declare(strict_types=1);

namespace App\Actions\Telegram;

use App\Models\User;

final class GetTelegramSettingsAction
{
    /** @return array<string, mixed>|null */
    public function execute(User $user): ?array
    {
        $integration = app(GetTelegramIntegrationAction::class)->execute($user);

        if ($integration === null) {
            return null;
        }

        return [
            'has_token' => ! empty($integration->getRawOriginal('bot_token')),
            'identity_verified' => $integration->bot_id !== null,
            'bot_username' => $integration->bot_username,
            'manager_chat_id' => $integration->manager_chat_id,
            'is_active' => $integration->is_active,
            'last_webhook_at' => $integration->last_webhook_at?->toIso8601String(),
            'webhook_url' => $integration->webhookUrl(),
        ];
    }
}
