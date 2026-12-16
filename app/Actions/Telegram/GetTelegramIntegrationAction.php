<?php

declare(strict_types=1);

namespace App\Actions\Telegram;

use App\Models\TelegramIntegration;
use App\Models\User;

final class GetTelegramIntegrationAction
{
    public function execute(User $user): ?TelegramIntegration
    {
        abort_unless($user->workspace_id !== null && $user->isOwner(), 403);

        return TelegramIntegration::query()->where('workspace_id', $user->workspace_id)->orderBy('id')->first();
    }
}
