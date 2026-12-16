<?php

declare(strict_types=1);

namespace App\Http\Requests;

class OwnerWorkspaceRequest extends WorkspaceRequest
{
    public function authorize(): bool
    {
        return parent::authorize() && $this->user()->isOwner();
    }
}
