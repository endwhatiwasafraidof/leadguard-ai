<?php

declare(strict_types=1);

namespace App\Actions\Dashboard;

use App\Actions\Leads\QualifyLeadAction;
use App\Actions\Telegram\GetTelegramIntegrationAction;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class SimulateWebhookAction
{
    public function execute(User $user, string $text): Lead
    {
        abort_unless($user->workspace_id !== null && $user->isOwner(), 403);
        $integration = app(GetTelegramIntegrationAction::class)->execute($user);
        if ($integration === null || ! $integration->is_active) {
            throw ValidationException::withMessages(['text' => 'Сначала сохраните и включите интеграцию Telegram.']);
        }
        $lead = app(QualifyLeadAction::class)->execute($integration, [
            'external_chat_id' => 'simulation-'.Str::uuid(),
            'telegram_username' => 'test_client', 'client_name' => 'Тестовый клиент',
        ], $text, (string) Str::uuid(), simulate: true);
        if ($lead === null) {
            throw ValidationException::withMessages(['text' => 'Нет активной подписки или квота лидов исчерпана.']);
        }

        return $lead;
    }
}
