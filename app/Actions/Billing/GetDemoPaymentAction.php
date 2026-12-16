<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Models\Payment;
use App\Models\User;
use App\Services\Billing\BillingEnvironment;

final class GetDemoPaymentAction
{
    public function execute(User $user, Payment $payment): Payment
    {
        abort_unless($user->workspace_id !== null && $user->isOwner(), 403);
        abort_unless(BillingEnvironment::enabledDriver() === 'demo' && $payment->provider === 'demo', 404);
        abort_unless($user->workspace_id !== null && $user->workspace_id === $payment->workspace_id, 404);

        return $payment;
    }
}
