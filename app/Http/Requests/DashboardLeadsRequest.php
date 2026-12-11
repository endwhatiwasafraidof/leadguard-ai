<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class DashboardLeadsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->workspace_id !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'temperature' => ['nullable', Rule::in(['hot', 'warm', 'cold', 'spam'])],
            'search' => ['nullable', 'string', 'max:255'],
        ];
    }
}
