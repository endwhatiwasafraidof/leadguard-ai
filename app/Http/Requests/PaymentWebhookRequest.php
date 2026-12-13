<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Services\Billing\BillingEnvironment;
use Illuminate\Foundation\Http\FormRequest;

final class PaymentWebhookRequest extends FormRequest
{
    public function authorize(): bool
    {
        $driver = BillingEnvironment::enabledDriver();
        if ($driver === 'yookassa') {
            return true;
        }
        if ($driver !== 'demo') {
            return false;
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
