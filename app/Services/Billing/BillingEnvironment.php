<?php

declare(strict_types=1);

namespace App\Services\Billing;

final class BillingEnvironment
{
    public static function allowsTestPayments(): bool
    {
        return app()->environment('local', 'testing') && config('app.env') === app()->environment();
    }

    public static function enabledDriver(): ?string
    {
        return match (config('services.billing.driver')) {
            'yookassa' => 'yookassa',
            'demo' => self::allowsTestPayments() ? 'demo' : null,
            default => null,
        };
    }
}
