<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Contracts\PaymentGatewayInterface;
use App\DTOs\GatewayPayment;
use App\Models\Payment;

final class DemoPaymentGateway implements PaymentGatewayInterface
{
    public function create(Payment $payment): GatewayPayment
    {
        return new GatewayPayment('demo-'.$payment->idempotency_key, route('billing.demo', $payment->id));
    }

    public function fetch(string $externalId): array
    {
        $payment = Payment::withoutGlobalScope('workspace')->where('provider', 'demo')->where('external_payment_id', $externalId)->firstOrFail();

        return ['id' => $externalId, 'status' => 'succeeded', 'paid' => true,
            'amount' => ['value' => $payment->amount, 'currency' => $payment->currency]];
    }
}
