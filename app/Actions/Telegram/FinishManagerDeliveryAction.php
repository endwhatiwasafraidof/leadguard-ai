<?php

declare(strict_types=1);

namespace App\Actions\Telegram;

use App\DTOs\ManagerSendResult;
use App\Models\Lead;
use App\Models\ManagerDelivery;
use App\Models\ManagerDeliveryAttempt;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;

final class FinishManagerDeliveryAction
{
    // A null result is a scheduler request to expire a lease, never an acknowledgement.
    public function execute(int $workspaceId, int $deliveryId, int $attemptId, ?ManagerSendResult $result): void
    {
        DB::transaction(function () use ($workspaceId, $deliveryId, $attemptId, $result): void {
            Workspace::whereKey($workspaceId)->lockForUpdate()->firstOrFail();
            $delivery = ManagerDelivery::withoutGlobalScope('workspace')->where('workspace_id', $workspaceId)
                ->where('current_attempt_id', $attemptId)->where('status', 'sending')
                ->lockForUpdate()->find($deliveryId);
            if (! $delivery) {
                return;
            }

            $attempt = ManagerDeliveryAttempt::withoutGlobalScope('workspace')->where('workspace_id', $workspaceId)
                ->where('manager_delivery_id', $deliveryId)->where('status', 'sending')
                ->lockForUpdate()->findOrFail($attemptId);
            if ($delivery->lease_expires_at->lte(now())) {
                $result = ManagerSendResult::unknown('lease_expired');
            } elseif ($result === null) {
                return;
            }

            $attempt->update([
                'finished_at' => now(), 'status' => $result->status, 'error_code' => $result->error,
                'telegram_chat_id' => $result->chatId, 'telegram_message_id' => $result->messageId,
            ]);
            $next = null;
            if ($result->retryAfter !== null && $result->retryAfter <= 86400 && $attempt->number < 3) {
                $next = now()->addSeconds(max($result->retryAfter, $attempt->number === 1 ? 10 : 30));
            }
            $delivery->update([
                'status' => $next ? 'pending' : $result->status, 'available_at' => $next,
                'lease_expires_at' => null, 'error_code' => $result->error,
            ]);
            if ($result->status === 'delivered') {
                $lead = Lead::withoutGlobalScope('workspace')->where('workspace_id', $workspaceId)
                    ->lockForUpdate()->findOrFail($delivery->lead_id);
                $lead->update(['status' => 'handoff']);
            }
        });
    }
}
