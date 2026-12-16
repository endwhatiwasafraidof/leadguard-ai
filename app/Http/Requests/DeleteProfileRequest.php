<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class DeleteProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        abort_if($user->workspace_id !== null && $user->isOwner(), 403,
            'Аккаунт владельца нельзя удалить. Компания останется без владельца.');

        return true;
    }

    public function rules(): array
    {
        return ['password' => ['required', 'current_password']];
    }
}
