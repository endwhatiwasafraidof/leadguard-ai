<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Models\Payment;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Billing\BillingEnvironment;

final class GetBillingPageAction
{
    /** @return array<string, mixed> */
    public function execute(User $user): array
    {
        abort_unless($user->workspace_id !== null && $user->isOwner(), 403);

        // Shared props contain only the current period. Keep past usage out of the available quota.
        $now = now();
        $expired = Subscription::where('workspace_id', $user->workspace_id)
            ->where('status', 'active')->where('starts_at', '<=', $now)->where('ends_at', '<=', $now)
            ->latest('ends_at')->first(['plan', 'ends_at']);

        return [
            'plans' => config('billing.plans'),
            'driver' => BillingEnvironment::enabledDriver(),
            'expiredPeriod' => $expired?->only(['plan', 'ends_at']),
            'payments' => Payment::where('workspace_id', $user->workspace_id)->orderByDesc('id')->paginate(20)->through(
                fn (Payment $payment): array => $payment->only(['id', 'amount', 'currency', 'status', 'paid_at', 'created_at']) + ['plan' => $payment->payload['plan'] ?? null]
            ),
        ];
    }
}
