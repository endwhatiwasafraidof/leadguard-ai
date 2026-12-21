<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Telegram\DeliverManagerAlertAction;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class DeliverManagerAlertJob implements ShouldQueue
{
    use Queueable;

    // Redis may restore a lost reservation. The persisted claim governs HTTP attempts.
    public int $tries = 3;

    public int $backoff = 10;

    public int $timeout = 30;

    public function __construct(public readonly int $workspaceId, public readonly int $deliveryId)
    {
        $this->onConnection(config('services.telegram.queue_connection') ?? config('queue.default'));
    }

    public function handle(DeliverManagerAlertAction $action): void
    {
        $action->execute($this->workspaceId, $this->deliveryId);
    }
}
