<?php

declare(strict_types=1);

namespace App\Http\Requests;

final class UpdateWorkspaceNameRequest extends WorkspaceRequest
{
    public function authorize(): bool
    {
        return parent::authorize() && $this->user()->isOwner();
    }

    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:120']];
    }
}
