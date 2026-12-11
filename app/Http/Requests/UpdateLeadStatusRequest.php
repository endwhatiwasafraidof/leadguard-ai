<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Lead;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateLeadStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $lead = $this->route('lead');

        return $lead instanceof Lead && $this->user()?->workspace_id !== null
            && $lead->workspace_id === $this->user()->workspace_id;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['status' => ['required', 'string', Rule::in(['new', 'qualifying', 'qualified', 'handoff', 'closed'])]];
    }
}
