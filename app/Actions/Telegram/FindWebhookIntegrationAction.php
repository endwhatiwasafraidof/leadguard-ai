<?php

declare(strict_types=1);

namespace App\Actions\Telegram;

use App\Models\TelegramIntegration;

final class FindWebhookIntegrationAction
{
    public function execute(string $secret): TelegramIntegration
    {
        // The secret, rather than a user-supplied workspace ID, establishes tenant context.
        return TelegramIntegration::withoutGlobalScope('workspace')->where('webhook_secret', $secret)
            ->where('is_active', true)->firstOrFail();
    }
}
