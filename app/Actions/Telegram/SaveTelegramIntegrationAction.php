<?php

declare(strict_types=1);

namespace App\Actions\Telegram;

use App\Models\TelegramIntegration;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Telegram\TelegramBotService;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class SaveTelegramIntegrationAction
{
    public function __construct(
        private readonly TelegramBotService $telegram,
        private readonly GetTelegramIntegrationAction $getIntegration,
    ) {}

    /** @param array{bot_token?: string|null, bot_username?: string|null, manager_chat_id?: string|null, is_active: bool|int|string} $data */
    public function execute(User $user, #[\SensitiveParameter] array $data): string
    {
        $before = $this->getIntegration->execute($user);
        $token = trim($data['bot_token'] ?? '');
        $botId = $before?->bot_id;
        if ($token === '' && ! $before?->getRawOriginal('bot_token')) {
            throw ValidationException::withMessages(['bot_token' => 'Укажите токен бота при первом сохранении.']);
        }
        if ($token !== '') {
            // Only the stored credential can establish an unverified legacy identity.
            if ($before && $botId === null) {
                $botId = $this->telegram->verifiedBotId($before->bot_token ?? '');
                if ($botId === null) {
                    throw ValidationException::withMessages(['bot_token' => 'Не удалось проверить прежнего бота. Если старый токен отозван, автоматическая замена невозможна. Настройки не изменились.']);
                }
            }
            $candidate = $before && $before->bot_id === null && $before->bot_token === $token
                ? $botId : $this->telegram->verifiedBotId($token);
            if ($candidate === null) {
                throw ValidationException::withMessages(['bot_token' => 'Telegram не подтвердил токен. Проверьте его и повторите попытку.']);
            }
            if ($botId !== null && $candidate !== $botId) {
                throw ValidationException::withMessages(['bot_token' => 'Токен принадлежит другому боту. Нужен токен прежнего бота.']);
            }
            $botId = $candidate;
        }

        DB::transaction(function () use ($user, $data, $before, $token, $botId): void {
            // Serialize initial saves for a workspace, including when no integration exists yet.
            Workspace::query()->whereKey($user->workspace_id)->lockForUpdate()->firstOrFail();
            $integration = TelegramIntegration::where('workspace_id', $user->workspace_id)
                ->orderBy('id')->lockForUpdate()->first();
            if ($before?->id !== $integration?->id || $before?->config_version !== $integration?->config_version
                || $before?->getRawOriginal('bot_token') !== $integration?->getRawOriginal('bot_token')) {
                throw ValidationException::withMessages(['bot_token' => 'Настройки уже изменились. Обновите страницу и проверьте данные перед сохранением.']);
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
            if ($token !== '') {
                $integration->bot_token = $token;
                $integration->bot_id = $botId;
            }
            $integration->config_version = ($before?->config_version ?? 0) + 1;
            $integration->save();
        });

        if ($token === '') {
            return 'Настройки Telegram-бота сохранены.';
        }

        return $before && $before->bot_token !== $token
            ? 'Токен обновлён. Telegram подтвердил того же бота. Привязка webhook не менялась.'
            : 'Токен проверен и сохранён. Доставку заявок проверьте отдельно.';
    }
}
