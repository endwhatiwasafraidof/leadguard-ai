<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Models\Payment;
use App\Models\User;
use Throwable;

final class ConfirmDemoPaymentAction
{
    public function __construct(
        private readonly GetDemoPaymentAction $guard,
        private readonly HandlePaymentWebhookAction $handler,
    ) {}

    /** @return array{success?: string, error?: string} */
    public function execute(User $user, Payment $payment): array
    {
        $payment = $this->guard->execute($user, $payment);
        if ($payment->status === 'succeeded') {
            return ['success' => 'Этот платёж уже был подтверждён. Повторная активация не выполнялась.'];
        }
        if (! $payment->canConfirmDemo()) {
            return ['error' => 'У платежа нет внешнего идентификатора. Подтверждение недоступно.'];
        }

        try {
            if ($this->handler->execute($payment->external_payment_id)) {
                return ['success' => 'Демо-оплата подтверждена. Тариф активирован на 30 дней.'];
            }
        } catch (Throwable $exception) {
            report($exception);
        }

        // A concurrent confirmation may have succeeded while this request was verifying.
        if ($payment->refresh()->status === 'succeeded') {
            return ['success' => 'Этот платёж уже был подтверждён. Повторная активация не выполнялась.'];
        }

        return ['error' => 'Оплата не подтверждена. Подписка не активирована.'];
    }
}
