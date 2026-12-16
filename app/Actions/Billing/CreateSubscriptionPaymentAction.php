<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Contracts\PaymentGatewayInterface;
use App\Models\Payment;
use App\Models\User;
use App\Services\Billing\BillingEnvironment;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final class CreateSubscriptionPaymentAction
{
    public function __construct(private readonly PaymentGatewayInterface $gateway) {}

    public function execute(User $user, string $plan): string
    {
        abort_unless($user->workspace_id !== null && $user->isOwner(), 403);
        $tariff = config('billing.plans.'.$plan);
        abort_unless(in_array($plan, ['pro', 'business'], true) && is_array($tariff), 422);
        $driver = BillingEnvironment::enabledDriver();
        if ($driver === null) {
            throw ValidationException::withMessages(['plan' => 'Оплата временно недоступна. Попробуйте позже.']);
        }

        $payment = Payment::create([
            'workspace_id' => $user->workspace_id, 'provider' => $driver,
            'idempotency_key' => (string) Str::uuid(), 'amount' => $tariff['price'], 'currency' => 'RUB', 'status' => 'pending',
            'payload' => ['plan' => $plan, 'leads_limit' => $tariff['leads_limit']],
        ]);
        try {
            $result = $this->gateway->create($payment);
            $payment->update(['external_payment_id' => $result->externalId, 'confirmation_url' => $result->confirmationUrl]);
        } catch (Throwable $exception) {
            report($exception);
            throw ValidationException::withMessages(['plan' => 'Не удалось создать оплату. Попробуйте позже.']);
        }

        return $result->confirmationUrl;
    }
}
