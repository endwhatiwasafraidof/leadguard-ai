<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Models\Payment;
use App\Models\User;

final class GetDemoPaymentAction
{
    public function execute(User $user, Payment $payment): Payment
    {
        abort_unless(config('services.billing.driver') === 'demo' && $payment->provider === 'demo', 404);
        abort_unless($user->workspace_id !== null && $user->workspace_id === $payment->workspace_id, 404);

        return $payment;
    }
}
