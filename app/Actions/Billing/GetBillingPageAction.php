<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Models\Payment;
use App\Models\User;

final class GetBillingPageAction
{
    /** @return array<string, mixed> */
    public function execute(User $user): array
    {
        abort_unless($user->workspace_id !== null, 403);

        return ['plans' => config('billing.plans'), 'driver' => config('services.billing.driver'),
            'payments' => Payment::where('workspace_id', $user->workspace_id)->orderByDesc('id')->paginate(20)->through(
                fn (Payment $payment): array => $payment->only(['id', 'amount', 'currency', 'status', 'paid_at', 'created_at']) + ['plan' => $payment->payload['plan'] ?? null]
            )];
    }
}
