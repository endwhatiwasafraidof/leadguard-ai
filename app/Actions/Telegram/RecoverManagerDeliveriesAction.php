<?php

declare(strict_types=1);

namespace App\Actions\Telegram;

use App\Jobs\DeliverManagerAlertJob;
use App\Models\ManagerDelivery;
use Illuminate\Support\Facades\Bus;

final class RecoverManagerDeliveriesAction
{
    public function __construct(private readonly FinishManagerDeliveryAction $finish) {}

    public function execute(): void
    {
        // A permanently failed client reply must not suppress all future alerts for this lead.
        ManagerDelivery::withoutGlobalScope('workspace')->where('status', 'pending')
            ->whereNull('available_at')->where('created_at', '<=', now()->subMinutes(15))
            ->update(['status' => 'skipped', 'error_code' => 'client_unconfirmed']);

        $expired = ManagerDelivery::withoutGlobalScope('workspace')->where('status', 'sending')
            ->where('lease_expires_at', '<=', now())->lazyById(100);
        foreach ($expired as $delivery) {
            $this->finish->execute($delivery->workspace_id, $delivery->id, $delivery->current_attempt_id, null);
        }

        // Dispatch is deliberately repeatable. Only a locked, due pending row grants a send.
        $ready = ManagerDelivery::withoutGlobalScope('workspace')->where('status', 'pending')
            ->where('available_at', '<=', now())->lazyById(100);
        foreach ($ready as $delivery) {
            Bus::dispatch(new DeliverManagerAlertJob($delivery->workspace_id, $delivery->id));
        }
    }
}
