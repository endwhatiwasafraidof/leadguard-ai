<?php

declare(strict_types=1);

namespace App\Http\Requests;

final class SimulateWebhookRequest extends WorkspaceRequest
{
    public function authorize(): bool
    {
        return parent::authorize() && $this->user()->isOwner();
    }

    public function rules(): array
    {
        return ['text' => ['required', 'string', 'max:4096']];
    }
}
