<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Billing\HandlePaymentWebhookAction;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class ProcessPaymentWebhookJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 30;

    public function __construct(public string $externalPaymentId)
    {
        $this->onConnection(config('services.billing.queue_connection', 'redis'));
    }

    public function backoff(): int
    {
        return 15;
    }

    public function handle(HandlePaymentWebhookAction $action): void
    {
        $action->execute($this->externalPaymentId);
    }
}
