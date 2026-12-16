<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

final class CheckoutRequest extends OwnerWorkspaceRequest
{
    public function rules(): array
    {
        return ['plan' => ['required', Rule::in(['pro', 'business'])]];
    }

    public function messages(): array
    {
        return [
            'plan.required' => 'Выберите тариф.',
            'plan.in' => 'Выбранный тариф недоступен для оплаты.',
        ];
    }
}
