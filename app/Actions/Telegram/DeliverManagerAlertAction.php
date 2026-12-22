<?php

declare(strict_types=1);

namespace App\Actions\Telegram;

use App\Models\Lead;
use App\DTOs\ManagerSendResult;
use App\Models\ManagerDelivery;
use App\Models\ManagerDeliveryAttempt;
use App\Models\TelegramIntegration;
use App\Models\Workspace;
use App\Services\Telegram\TelegramBotService;
use Illuminate\Support\Facades\DB;

final class DeliverManagerAlertAction
{
    public function __construct(
        private readonly TelegramBotService $telegram,
        private readonly FinishManagerDeliveryAction $finish,
    ) {}

    public function execute(int $workspaceId, int $deliveryId): void
    {
        $claim = DB::transaction(function () use ($workspaceId, $deliveryId): ?array {
            if (! Workspace::whereKey($workspaceId)->lockForUpdate()->first()) {
                return null;
            }
            $delivery = ManagerDelivery::withoutGlobalScope('workspace')->where('workspace_id', $workspaceId)
                ->where('status', 'pending')->where('available_at', '<=', now())->lockForUpdate()->find($deliveryId);
            if (! $delivery) {
                return null;
            }
            $lead = Lead::withoutGlobalScope('workspace')->where('workspace_id', $workspaceId)
                ->lockForUpdate()->findOrFail($delivery->lead_id);
            $integration = TelegramIntegration::withoutGlobalScope('workspace')->where('workspace_id', $workspaceId)
                ->where('is_active', true)->find($delivery->telegram_integration_id);
            if ($lead->status === 'handoff' || ! $integration) {
                $delivery->update([
                    'status' => 'skipped', 'available_at' => null,
                    'error_code' => $integration ? 'already_handed_off' : 'integration_unavailable',
                ]);

                return null;
            }

            $number = ManagerDeliveryAttempt::withoutGlobalScope('workspace')->where('workspace_id', $workspaceId)
                ->where('manager_delivery_id', $deliveryId)->count() + 1;
            $attempt = ManagerDeliveryAttempt::create([
                'workspace_id' => $workspaceId, 'manager_delivery_id' => $deliveryId,
                'number' => $number, 'status' => 'sending', 'started_at' => now(),
            ]);
            $delivery->update([
                'status' => 'sending', 'current_attempt_id' => $attempt->id,
                'available_at' => null, 'lease_expires_at' => now()->addSeconds(45), 'error_code' => null,
            ]);

            return [$delivery, $attempt->id];
        });
        if ($claim === null) {
            return;
        }

        [$delivery, $attemptId] = $claim;
        // A worker can be suspended after commit and resume after the lease has expired.
        // Resolve the credential and lease together. A later rotation cannot cancel in-flight HTTP.
        $integration = TelegramIntegration::withoutGlobalScope('workspace')->where('workspace_id', $workspaceId)
            ->where('is_active', true)->whereKey($delivery->telegram_integration_id)
            ->whereExists(ManagerDelivery::withoutGlobalScope('workspace')->where('workspace_id', $workspaceId)
                ->whereKey($deliveryId)->where('current_attempt_id', $attemptId)->where('status', 'sending')
                ->where('lease_expires_at', '>', now())->select('id'))
            ->first();
        if (! $integration) {
            // No HTTP started. Finish still rejects stale IDs and expires overdue claims.
            $this->finish->execute($workspaceId, $deliveryId, $attemptId, ManagerSendResult::unavailable());

            return;
        }
        $result = $this->telegram->sendManagerCard($integration->bot_token, $delivery->chat_id, $delivery->card);
        $this->finish->execute($workspaceId, $deliveryId, $attemptId, $result);
    }
}
