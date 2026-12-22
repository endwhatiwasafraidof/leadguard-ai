<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Actions\Telegram\GetTelegramIntegrationAction;
use Illuminate\Validation\Rule;

final class SaveTelegramIntegrationRequest extends OwnerWorkspaceRequest
{
    /** @return array<string, string> */
    public function messages(): array
    {
        return ['bot_token.*' => 'Вставьте токен целиком, без пробелов.'];
    }

    protected function prepareForValidation(): void
    {
        $username = $this->input('bot_username');
        if (is_string($username)) {
            $this->merge(['bot_username' => ltrim($username, '@') ?: null]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $integration = app(GetTelegramIntegrationAction::class)->execute($this->user());

        return [
            'bot_token' => [Rule::requiredIf($integration === null || empty($integration->getRawOriginal('bot_token'))), 'nullable', 'string', 'max:256', 'regex:/\A[0-9]+:[A-Za-z0-9_-]+\z/'],
            'bot_username' => ['nullable', 'string', 'min:5', 'max:32', 'regex:/\A[A-Za-z][A-Za-z0-9_]*\z/'],
            'manager_chat_id' => ['nullable', 'string', 'max:64', 'regex:/\A-?[0-9]+\z/'],
            'is_active' => ['required', 'boolean'],
        ];
    }
}
