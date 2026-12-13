<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Contracts\PaymentGatewayInterface;
use App\DTOs\GatewayPayment;
use App\Models\Payment;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class YooKassaPaymentGateway implements PaymentGatewayInterface
{
    private function client(): PendingRequest
    {
        $shop = config('services.billing.shop_id');
        $key = config('services.billing.secret_key');
        if (! $shop || ! $key) {
            throw new RuntimeException('YooKassa credentials are not configured.');
        }

        return Http::withBasicAuth($shop, $key)->asJson()->connectTimeout(5)->timeout(10)->withOptions(['allow_redirects' => false]);
    }

    public function create(Payment $payment): GatewayPayment
    {
        $response = $this->client()->withHeaders(['Idempotence-Key' => $payment->idempotency_key])
            ->post('https://api.yookassa.ru/v3/payments', [
                'amount' => ['value' => $payment->amount, 'currency' => 'RUB'], 'capture' => true,
                'confirmation' => ['type' => 'redirect', 'return_url' => route('billing.index')],
                'description' => 'LeadGuard AI: '.$payment->payload['plan'],
                'metadata' => ['payment_id' => (string) $payment->id],
            ])->throw();
        $id = $response->json('id');
        $url = $response->json('confirmation.confirmation_url');
        if (! is_string($id) || ! is_string($url) || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new RuntimeException('Invalid payment gateway response.');
        }

        return new GatewayPayment($id, $url);
    }

    public function fetch(string $externalId): array
    {
        $response = $this->client()->get('https://api.yookassa.ru/v3/payments/'.rawurlencode($externalId))->throw();
        $data = $response->successful() ? $response->json() : null;
        if (! is_array($data)) {
            throw new RuntimeException('Invalid payment gateway response.');
        }

        return $data;
    }
}
