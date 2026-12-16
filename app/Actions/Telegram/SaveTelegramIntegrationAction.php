<?php

declare(strict_types=1);

namespace App\Actions\Telegram;

use App\Models\TelegramIntegration;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class SaveTelegramIntegrationAction
{
    /** @param array{bot_token?: string|null, bot_username?: string|null, manager_chat_id?: string|null, is_active: bool|int|string} $data */
    public function execute(User $user, array $data): void
    {
        abort_unless($user->workspace_id !== null && $user->isOwner(), 403);

        DB::transaction(function () use ($user, $data): void {
            // Serialize initial saves for a workspace, including when no integration exists yet.
            Workspace::query()->whereKey($user->workspace_id)->lockForUpdate()->firstOrFail();
            $integration = app(GetTelegramIntegrationAction::class)->execute($user);
            $token = $data['bot_token'] ?? null;

            if (($token === null || trim($token) === '') && ($integration === null || empty($integration->getRawOriginal('bot_token')))) {
                throw ValidationException::withMessages(['bot_token' => 'Укажите токен бота при первом сохранении.']);
            }

            $integration ??= new TelegramIntegration([
                'workspace_id' => $user->workspace_id,
                'webhook_secret' => Str::random(48),
            ]);
            $integration->fill(Arr::only($data, ['bot_username', 'manager_chat_id', 'is_active']));
            if ($integration->exists) {
                // Prepare pre-migration integrations under the same workspace lock.
                $integration->prepareWebhookHeaderSecret();
            }
            if ($token !== null && trim($token) !== '') {
                $integration->bot_token = $token;
            }
            $integration->save();
        });
    }
}
