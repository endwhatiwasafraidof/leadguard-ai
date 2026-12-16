<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Telegram\GetTelegramSettingsAction;
use App\Actions\Telegram\RegisterTelegramWebhookAction;
use App\Actions\Telegram\SaveTelegramIntegrationAction;
use App\Http\Requests\SaveTelegramIntegrationRequest;
use App\Http\Requests\OwnerWorkspaceRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class TelegramIntegrationController extends Controller
{
    public function index(OwnerWorkspaceRequest $request, GetTelegramSettingsAction $action): Response
    {
        return Inertia::render('Settings/Telegram', ['integration' => $action->execute($request->user())]);
    }

    public function store(SaveTelegramIntegrationRequest $request, SaveTelegramIntegrationAction $action): RedirectResponse
    {
        $action->execute($request->user(), $request->validated());

        return to_route('integrations.telegram.index', status: 303)->with('success', 'Настройки Telegram-бота сохранены.');
    }

    public function registerWebhook(OwnerWorkspaceRequest $request, RegisterTelegramWebhookAction $action): RedirectResponse
    {
        $result = $action->execute($request->user());

        return to_route('integrations.telegram.index', status: 303)
            ->with($result['success'] ? 'success' : 'error', $result['message']);
    }
}
