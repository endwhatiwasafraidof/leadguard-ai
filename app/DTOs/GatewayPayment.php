<?php

declare(strict_types=1);

namespace App\DTOs;

final readonly class GatewayPayment
{
    public function __construct(public string $externalId, public string $confirmationUrl) {}
}
