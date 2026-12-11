<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class PaymentWebhookRequest extends FormRequest
{
    public function authorize(): bool
    {
        if (config('services.billing.driver') === 'yookassa') {
            return true;
        }
        $secret = config('services.billing.webhook_secret');

        return is_string($secret) && $secret !== '' && hash_equals($secret, (string) $this->header('X-Billing-Webhook-Secret'));
    }

    public function rules(): array
    {
        return ['type' => ['required', 'in:notification'], 'event' => ['required', 'string', 'max:64'],
            'object.id' => ['required', 'string', 'max:128'], 'object.status' => ['required', 'string', 'max:32']];
    }
}
