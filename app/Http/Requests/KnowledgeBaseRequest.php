<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

final class KnowledgeBaseRequest extends WorkspaceRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['category' => ['nullable', Rule::in(['pricing', 'faq', 'general'])]];
    }
}
