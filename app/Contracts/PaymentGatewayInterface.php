<?php

declare(strict_types=1);

namespace App\Contracts;

use App\DTOs\GatewayPayment;
use App\Models\Payment;

interface PaymentGatewayInterface
{
    public function create(Payment $payment): GatewayPayment;

    /** @return array<string, mixed> */
    public function fetch(string $externalId): array;
}
